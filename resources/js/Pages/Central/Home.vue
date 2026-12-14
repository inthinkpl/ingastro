<script setup>
import { ref, computed } from 'vue';
import { Head, Link } from '@inertiajs/vue3';
import { 
    Utensils, ShoppingCart, ChefHat, Truck, PackageCheck, 
    Gift, Clock, CheckCircle2, ArrowRight, ShieldCheck, Sparkles, Zap, Calculator,
    Building2, Store, Coffee, Pizza, Flame, Check, Layers, Share2, QrCode,
    TabletSmartphone, Receipt, Wifi, TrendingUp, HelpCircle, ChevronDown, Mail, X, BarChart3, Globe, Rocket, Menu
} from 'lucide-vue-next';
import CookieBanner from '@/Components/CookieBanner.vue';

// Stan menu mobilnego (hamburger)
const isMobileMenuOpen = ref(false);

// Kompletna lista modułów w ofercie z cenami dla każdego typu gastronomii
const modules = ref([
    {
        key: 'pos',
        name: 'Kasa POS & Sprzedaż w Lokalu',
        price: 69,
        icon: ShoppingCart,
        desc: 'Szybkie przyjmowanie zamówień przy ladzie i stolikach, bonowanie, modyfikatory dań oraz obsługa drukarek fiskalnych i e-paragonów.'
    },
    {
        key: 'shop',
        name: 'Sklep E-Commerce Online & Mini-CMS',
        price: 79,
        icon: Utensils,
        desc: 'Własna strona internetowa i system zamówień online bez prowizji dla portali. Wbudowany Mini-CMS, kreator pizzy pół na pół i płatności online.'
    },
    {
        key: 'custom_domain',
        name: 'Własna Domena (White-Label URL)',
        price: 29,
        icon: Globe,
        desc: 'Podłącz do 3 własnych domen lub subdomen (np. zamow.mojarestauracja.pl) z weryfikacją rekordów DNS, monitorem SSL i pełnym brandingiem lokalu.'
    },
    {
        key: 'qr_ordering',
        name: 'Zamawianie przy Stoliku (QR Menu)',
        price: 39,
        icon: QrCode,
        desc: 'Klienci skanują kod QR na stoliku, przeglądają kartę w telefonie i składają zamówienie bezpośrednio na kuchnię lub bar bez czekania na kelnera.'
    },
    {
        key: 'kds',
        name: 'Ekran Kuchenny (KDS)',
        price: 49,
        icon: ChefHat,
        desc: 'Brak papierowych bonów. Kucharze i osoby przy grillu/piecu widzą czas, priorytety zamówień oraz przycisk szybkiej pauzy („Tabaka”).'
    },
    {
        key: 'delivery',
        name: 'Moduł & Aplikacja dla Kurierów',
        price: 59,
        icon: Truck,
        desc: 'Nawigacja GPS, automatyczne przypisywanie stref dostaw, optymalizacja tras kierowców oraz rozliczanie gotówki.'
    },
    {
        key: 'inventory_bom',
        name: 'Magazyn & Receptury BOM',
        price: 49,
        icon: PackageCheck,
        desc: 'Automatyczne schodzenie surowców ze stanu po każdym sprzedanym daniu, gospodarka dwumagazynowa (MM) oraz cennik składników Extra.'
    },
    {
        key: 'loyalty',
        name: 'Program Lojalnościowy & Kody',
        price: 39,
        icon: Gift,
        desc: 'Portfel punktów za zakupy po numerze telefonu, weryfikacja SMS OTP, automatyczne promocje koszykowe oraz kody rabatowe.'
    },
    {
        key: 'rcp',
        name: 'Rejestracja Czasu Pracy (RCP)',
        price: 29,
        icon: Clock,
        desc: 'Ewidencja godzin pracy kelnerów, kucharzy i kurierów, kontrola przerw, logowanie kodem PIN i zestawienia do wypłat.'
    },
    {
        key: 'pyszne_integration',
        name: 'Integracja Pyszne.pl (KDS & BOM)',
        price: 79,
        icon: Share2,
        desc: 'Automatyczny odbiór zamówień z Pyszne.pl na Ekran Kuchenny (KDS) oraz zdejmowanie surowców ze stanu (BOM). Dwukierunkowa synchronizacja statusów.'
    },
    {
        key: 'multi_location',
        name: 'Moduł Sieciowy Multi-Lokal',
        price: 99,
        icon: Building2,
        desc: 'Zarządzanie wieloma punktami gastronomicznymi z jednego konta. Osobne KDS, magazyny, strefy dostaw i wybór lokalu przez klienta.'
    }
]);

// Aktywna zakładka w podglądzie ekranów modułów
const activePreviewModule = ref('pos');

// Szczegółowe podglądy ekranów dla wszystkich modułów systemu
const modulePreviews = [
    {
        key: 'pos',
        title: 'Kasa POS & Sprzedaż w Lokalu',
        tagline: 'Niebywale szybkie przyjmowanie zamówień przy ladzie i na stolikach',
        description: 'Intuicyjny interfejs dotykowy zaprojektowany tak, aby skrócić czas obsługi klienta do minimum. Pozwala na szybkie modyfikacje dań (sosy, stopień wysmażenia, składniki pizzy), zarządzanie otwartymi rachunkami stolikowymi oraz fiskalizację na drukarkach Posnet, Novitus, Elzab lub kasie wirtualnej.',
        bullets: [
            'Błyskawiczne modyfikatory dań i dodatków',
            'Obsługa otwartych rachunków stolikowych i płatności mieszanych',
            'Wsparcie dla drukarek fiskalnych (mostek LAN/USB) oraz e-Paragonów'
        ],
        badge: 'Terminale & Kasy',
        image: '/images/kasa-pos.webp'
    },
    {
        key: 'shop',
        title: 'Sklep E-Commerce Online & Mini-CMS',
        tagline: 'Własna strona internetowa lokalu i zamówienia online bez prowizji',
        description: 'Zbuduj własną bazę klientów i nie dziel się marżą z portalami dostaw. W pakiecie otrzymujesz gotową wizytówkę WWW z własnym Mini-CMS (baner Hero, sekcja O nas, mapa, polityka prywatności, motyw jasny/ciemny), konfiguratorem pizzy pół na pół oraz automatycznym upsellingiem w koszyku.',
        bullets: [
            '0% prowizji od wartości zamówień online',
            'Wbudowany kreator pizzy pół na pół oraz dopłaty za składniki Extra',
            'Integracja z płatnościami online (PayU / Stripe) oraz śledzenie statusu zamówienia na żywo'
        ],
        badge: 'E-Commerce & Strona WWW',
        image: 'https://images.unsplash.com/photo-1526304640581-d334cdbbf45e?auto=format&fit=crop&w=1200&q=80'
    },
    {
        key: 'custom_domain',
        title: 'Własna Domena (White-Label URL)',
        tagline: 'Sprzedawaj pod własnym adresem internetowym zamiast subdomeny platformy',
        description: 'Wzmocnij rozpoznawalność marki swojego lokalu i buduj pełne zaufanie klientów. Podłącz do 3 własnych domen lub subdomen (np. zamow.mojarestauracja.pl) w kilka minut za pomocą rekordu CNAME lub A, korzystając z wbudowanej weryfikacji DNS i monitoringu certyfikatu SSL.',
        bullets: [
            'Możliwość podpięcia do 3 własnych domen lub subdomen dla jednego lokalu',
            'Automatyczna weryfikacja rekordów DNS (CNAME / A) oraz statusu certyfikatu SSL',
            'Wbudowana ochrona Anti-Lockout zapobiegająca utracie dostępu do panelu'
        ],
        badge: 'Branding & White-Label',
        image: 'https://images.unsplash.com/photo-1460925895917-afdab827c52f?auto=format&fit=crop&w=1200&q=80'
    },
    {
        key: 'qr_ordering',
        title: 'Zamawianie przy Stoliku (QR Menu)',
        tagline: 'Szybsza rotacja stolików i wyższy średni rachunek bez angażowania kelnera',
        description: 'Wygeneruj dedykowane kody QR dla każdego numeru stolika bezpośrednio z panelu administracyjnego. Gość skanuje kod smartfonem, wybiera dania z interaktywnej karty i wysyła zamówienie prosto na ekran kuchni KDS z przypisanym numerem stolika.',
        bullets: [
            'Generator kodów QR do wydruku na stoliki jednym kliknięciem',
            'Automatyczne rozpoznawanie numeru stolika w koszyku klienta',
            'Bezpośrednie przekierowanie zamówienia na KDS i wydawkę kelnerską'
        ],
        badge: 'Samoobsługa & QR',
        image: 'https://images.unsplash.com/photo-1517248135467-4c7edcad34c4?auto=format&fit=crop&w=1200&q=80'
    },
    {
        key: 'kds',
        title: 'Ekran Kuchenny KDS',
        tagline: 'Koniec z gubieniem papierowych bonów na kuchni',
        description: 'Zamówienia z kasy POS, stolików QR i sklepu online natychmiast trafiają na ekrany kucharzy i pizzaiolo. Timer podświetla dania wymagające uwagi, a funkcja „Tabaka” pozwala jednym kliknięciem czasowo wstrzymać zamówienia online przy dużym obłożeniu kuchni.',
        bullets: [
            'Czytelne karty zamówień z wyraźnymi modyfikatorami (+ Extra / - Bez)',
            'Statusy przygotowania w czasie rzeczywistym i powiadomienia dźwiękowe',
            'Przycisk „Tabaka” do natychmiastowego wstrzymania zamówień z WWW na 30–120 min'
        ],
        badge: 'Kuchnia & Szef Kuchni',
        image: 'https://images.unsplash.com/photo-1556910103-1c02745aae4d?auto=format&fit=crop&w=1200&q=80'
    },
    {
        key: 'delivery',
        title: 'Aplikacja dla Kurierów',
        tagline: 'Brak pomyłek w adresach i pełna kontrola nad gotówką',
        description: 'Aplikacja mobilna dla kierowców pokazuje optymalną kolejność przystanków, nawiguje do klienta i pozwala na szybki kontakt telefoniczny 1 kliknięciem. Menedżer w lokalu widzi pozycję kurierów na mapie, zarządza strefami dostaw oraz rozlicza zebraną gotówkę.',
        bullets: [
            'Automatyczne przydzielanie stref dostaw, opłat i minimalnej kwoty zamówienia',
            'Geolokalizacja adresów, optymalizacja tras i nawigacja GPS dla kierowców',
            'Szybkie rozliczanie zmian i zebranej gotówki przez kurierów'
        ],
        badge: 'Dostawy & Logistyka',
        image: 'https://images.unsplash.com/photo-1526367790999-0150786686a2?auto=format&fit=crop&w=1200&q=80'
    },
    {
        key: 'inventory_bom',
        title: 'Magazyn & Receptury BOM (Bill of Materials)',
        tagline: 'Precyzyjna kontrola zużycia składników, stanów i marży dań',
        description: 'Powiąż warianty produktów z konkretnymi surowcami w magazynie. System obsługuje gospodarkę dwumagazynową (Magazyn Główny i Magazyn Lokalny z dokumentami przesunięć MM), automatycznie zdejmuje składniki przy sprzedaży oraz pozwala ustalać ceny dopłat za składniki Extra.',
        bullets: [
            'Automatyczny ubytek surowców przy sprzedaży (z uwzględnieniem modyfikacji klienta)',
            'Gospodarka dwumagazynowa (Magazyn Główny ➔ Lokalny) i alerty minimum logistycznego',
            'Indywidualne stawki dopłat za składniki Extra widoczne dla klienta w sklepie'
        ],
        badge: 'Magazyn & Food Cost',
        image: 'https://images.unsplash.com/photo-1586528116311-ad8dd3c8310d?auto=format&fit=crop&w=1200&q=80'
    },
    {
        key: 'loyalty',
        title: 'Program Lojalnościowy & Kody Rabatowe',
        tagline: 'Zamień jednorazowych gości w stałych, powracających klientów',
        description: 'Klienci automatycznie zbierają punkty powiązane z ich numerem telefonu przy każdym zamówieniu. Przy kolejnym zakupie mogą wymienić zebrane punkty na zniżkę potwierdzoną bezpiecznym kodem SMS OTP lub skorzystać z kodów rabatowych i promocji automatycznych.',
        bullets: [
            'Automatyczne naliczanie punktów za każde opłacone zamówienie',
            'Bezpieczna realizacja zniżki punktowej potwierdzana kodem SMS OTP',
            'Kreator kodów rabatowych (kwotowych i procentowych) oraz promocji koszykowych'
        ],
        badge: 'Marketing & Retencja',
        image: 'https://images.unsplash.com/photo-1556742049-0cfed4f6a45d?auto=format&fit=crop&w=1200&q=80'
    },
    {
        key: 'rcp',
        title: 'Rejestracja Czasu Pracy (RCP)',
        tagline: 'Ewidencja godzin pracy i sprawne rozliczenia zespołu',
        description: 'Pracownicy rejestrują rozpoczęcie zmiany, przerwy i zakończenie pracy na dedykowanym ekranie w lokalu. Menedżer otrzymuje przejrzysty rejestr obecności, kontroluje uprawnienia ról (Admin, Menedżer, Kelner, Kucharz, Kierowca) i unika rozbieżności przy wypłatach.',
        bullets: [
            'Szybkie odbijanie wejść, wyjść i przerw przez pracowników w lokalu',
            'Pełna historia zmian oraz kontrola przepracowanych godzin',
            'Macierz uprawnień ról dopasowana do stanowisk w gastronomii'
        ],
        badge: 'Kadry & Zespół',
        image: 'https://images.unsplash.com/photo-1454165804606-c3d57bc86b40?auto=format&fit=crop&w=1200&q=80'
    },
    {
        key: 'pyszne_integration',
        title: 'Integracja Pyszne.pl (KDS & BOM)',
        tagline: 'Automatyzacja zamówień z portalu bez ręcznego przepisywania',
        description: 'Zamówienia z Pyszne.pl wpadają bezpośrednio na ekran kuchni (KDS) z zachowaniem wszystkich modyfikatorów i uwag klienta. Po zmianie etapu przygotowania na kuchni system automatycznie aktualizuje status zamówienia w portalu i rozlicza surowce z magazynu.',
        bullets: [
            'Brak ręcznego przepisywania zamówień z tabletu na kasę POS',
            'Dwukierunkowa synchronizacja statusów (w przygotowaniu, w dostawie, zrealizowane)',
            'Pełne rozliczenie zużycia surowców z receptur BOM'
        ],
        badge: 'Integracje & Automatyzacja',
        image: 'https://images.unsplash.com/photo-1555396273-367ea4eb4db5?auto=format&fit=crop&w=1200&q=80'
    },
    {
        key: 'multi_location',
        title: 'Moduł Sieciowy Multi-Lokal',
        tagline: 'Zarządzaj całą siecią lokali z jednego panelu centrali',
        description: 'Prowadzisz restaurację w kilku punktach miasta lub sieć franczyzową? Moduł Multi-Lokal pozwala na przełączanie się między lokalami jednym kliknięciem, osobne ekrany KDS dla każdej kuchni, niezależne stany magazynowe oraz wybór punktu przez klienta na stronie.',
        bullets: [
            'Przełącznik wyboru lokalu na stronie głównej sklepu dla klientów',
            'Osobne KDS, strefy dostaw, stany magazynowe i raporty dla każdego punktu',
            'Szybkie przełączanie kontekstu lokalu w panelu zarządzania'
        ],
        badge: 'Sieciówki & Multi-Branch',
        image: 'https://images.unsplash.com/photo-1552566626-52f8b828add9?auto=format&fit=crop&w=1200&q=80'
    }
];

const currentPreview = computed(() => {
    return modulePreviews.find(p => p.key === activePreviewModule.value) || modulePreviews[0];
});

// Typy lokali gastronomicznych w Polsce
const venueTypes = [
    { name: 'Kebab & Fast Food', icon: Flame, desc: 'Szybkie modyfikatory (sosy, mięsa), numery do wydawki, błyskawiczna obsługa kolejki.' },
    { name: 'Restauracje & Pizzerie', icon: Pizza, desc: 'Pełna obsługa sali, stolików QR, dzielenie pizzy na pół oraz zarządzanie dostawami.' },
    { name: 'Kawiarnie, Piekarnie & Burgerownie', icon: Coffee, desc: 'Szybka sprzedaż przy ladzie, nabijanie zestawów i moduł lojalnościowy.' },
    { name: 'Food Trucki & Multi-Location', icon: Store, desc: 'Mobilny POS oraz centralne zarządzanie menu i magazynem dla wielu punktów.' },
];

// 3 kroki uruchomienia
const onboardingSteps = [
    {
        step: '01',
        title: 'Rejestrujesz lokal w 2 minuty',
        desc: 'Zakładasz darmowe konto próbne bez podawania karty płatniczej i od razu otrzymujesz własny panel oraz adres strony www dla lokalu.'
    },
    {
        step: '02',
        title: 'Konfigurujesz menu i moduły',
        desc: 'Dodajesz swoje dania, warianty, strefy dostaw oraz wybierasz tylko te funkcje, których faktycznie potrzebujesz w swojej gastronomii.'
    },
    {
        step: '03',
        title: 'Sprzedajesz na sali i online',
        desc: 'Przyjmujesz zamówienia na POS, kuchni KDS, przy stolikach QR i przez własny sklep internetowy — bez płacenia prowizji od obrotu.'
    }
];

// FAQ - Najczęściej zadawane pytania
const openFaqIndex = ref(0);
const faqs = [
    {
        question: 'Czy muszę podpisywać umowę długoterminową?',
        answer: 'Nie. InGastro działa w elastycznym modelu miesięcznym SaaS bez zobowiązań długoterminowych. Możesz zrezygnować lub zmienić zestaw aktywnych modułów w dowolnym momencie.'
    },
    {
        question: 'Czy muszę kupować specjalny terminal POS lub tablet od Was?',
        answer: 'Nie musisz kupować żadnego dedykowanego sprzętu. System działa w przeglądarce internetowej oraz jako aplikacja PWA na dowolnym tablecie (Android / iPad), laptopie, terminalu dotykowym Windows czy smartfonie kuriera.'
    },
    {
        question: 'Co dzieje się po zakończeniu 14-dniowego okresu próbnego?',
        answer: 'W zakładce Subskrypcja wybierasz moduły, z których chcesz dalej korzystać, i opłacasz wybrany zestaw online. Wszystkie wprowadzone wcześniej dania, zdjęcia, receptury i ustawienia zostają zachowane.'
    },
    {
        question: 'Czy mogę dokupić lub wyłączyć pojedynczy moduł w trakcie działania lokalu?',
        answer: 'Tak. W każdej chwili możesz rozszerzyć swój system np. o własną domenę, aplikację dla kurierów, magazyn BOM, integrację z Pyszne.pl czy obsługę wielu lokali.'
    },
    {
        question: 'Jak wygląda kwestia paragonów fiskalnych i NIP na paragonie?',
        answer: 'System obsługuje oznaczanie paragonów ręcznych, współpracę z drukarkami fiskalnymi Posnet, Novitus i Elzab przez lokalny mostek wydruku oraz kasy wirtualne / e-Paragony. Zarówno kelner na POS, jak i klient w koszyku online mogą podać numer NIP nabywcy.'
    },
    {
        question: 'Czy dane mojego lokalu i baza klientów są bezpieczne?',
        answer: 'Tak. Każdy lokal działa w odizolowanym środowisku z własną bazą danych, szyfrowanym połączeniem SSL, automatycznymi kopiami zapasowymi oraz pełną zgodnością z RODO.'
    }
];

const toggleFaq = (idx) => {
    openFaqIndex.value = openFaqIndex.value === idx ? null : idx;
};

// Modale dokumentów prawnych w stopce
const legalModalType = ref(null); // 'terms' | 'privacy' | null

// 1. INTERAKTYWNY KALKULATOR OSZCZĘDNOŚCI (PORTALE VS INGASTRO)
const monthlyDeliveryRevenue = ref(25000);
const portalCommissionPercent = ref(28);
const ingastroComparisonPlanCost = 197; // POS (69) + Sklep (79) + KDS (49)

const monthlyPortalCost = computed(() =>
    Math.round((monthlyDeliveryRevenue.value * portalCommissionPercent.value) / 100)
);

const monthlySavings = computed(() =>
    Math.max(0, monthlyPortalCost.value - ingastroComparisonPlanCost)
);

const yearlySavings = computed(() => monthlySavings.value * 12);

const formatPln = (value) =>
    new Intl.NumberFormat('pl-PL', {
        style: 'currency',
        currency: 'PLN',
        maximumFractionDigits: 0,
    }).format(value);

// 2. KALKULATOR MODUŁOWY CENNIKA
const selectedKeys = ref(['pos', 'shop', 'kds']);

const toggleModule = (key) => {
    if (key === 'pos') return;

    if (selectedKeys.value.includes(key)) {
        selectedKeys.value = selectedKeys.value.filter(k => k !== key);
        if (key === 'shop') {
            selectedKeys.value = selectedKeys.value.filter(k => k !== 'qr_ordering');
        }
    } else {
        selectedKeys.value.push(key);
        if (key === 'qr_ordering' && !selectedKeys.value.includes('shop')) {
            selectedKeys.value.push('shop');
        }
    }
};

const calculatedTotal = computed(() => {
    return modules.value
        .filter(m => selectedKeys.value.includes(m.key))
        .reduce((sum, m) => sum + m.price, 0);
});

const scrollToSection = (id) => {
    isMobileMenuOpen.value = false;
    const el = document.getElementById(id);
    if (el) {
        el.scrollIntoView({ behavior: 'smooth' });
    }
};

// Otwieranie interaktywnego konta demo w nowej karcie z odpowiednią rolą
const openDemo = (path = '/dashboard', role = 'admin') => {
    isMobileMenuOpen.value = false;
    const protocol = window.location.protocol;
    const cleanHost = window.location.host.replace(/^(www|demo)\./, '');
    const demoBase = `${protocol}//demo.${cleanHost}`;

    if (path === '/') {
        window.open(`${demoBase}/`, '_blank');
    } else {
        window.open(
            `${demoBase}/demo-login?to=${encodeURIComponent(path)}&role=${encodeURIComponent(role)}`,
            '_blank'
        );
    }
};
</script>

<template>
    <Head title="InGastro - Elastyczny System do zarządzania lokalami gastronomicznymi" />

    <div class="min-h-screen bg-slate-50 text-slate-800 font-sans antialiased selection:bg-amber-500 selection:text-white">
        
        <!-- PASEK NAWIGACJI -->
        <header class="bg-white/95 backdrop-blur-md border-b border-slate-200 sticky top-0 z-50 shadow-sm">
            <div class="max-w-7xl mx-auto px-6 py-4 flex items-center justify-between gap-4">
                <a href="#" @click="isMobileMenuOpen = false" class="flex items-center space-x-3 shrink-0">
                    <div class="p-2.5 bg-amber-500 rounded-xl text-slate-950 font-black shadow-md shadow-amber-500/20">
                        <Utensils class="w-6 h-6" />
                    </div>
                    <span class="text-2xl font-black text-slate-900 tracking-tight">InGastro <span class="text-amber-500">SaaS</span></span>
                </a>

                <!-- NAWIGACJA DESKTOP -->
                <nav class="hidden lg:flex items-center space-x-7 text-xs font-bold uppercase tracking-wider text-slate-600">
                    <button type="button" @click="scrollToSection('dlaczego-ingastro')" class="hover:text-amber-600 transition cursor-pointer">
                        Kalkulator Oszczędności
                    </button>
                    <button type="button" @click="scrollToSection('sprzet')" class="hover:text-amber-600 transition cursor-pointer">
                        Sprzęt & Fiskalizacja
                    </button>
                    <button type="button" @click="scrollToSection('kalkulator')" class="hover:text-amber-600 transition cursor-pointer">
                        Cennik Modułów
                    </button>
                    <button type="button" @click="scrollToSection('moduly')" class="hover:text-amber-600 transition cursor-pointer">
                        Moduły
                    </button>
                    <button type="button" @click="scrollToSection('faq')" class="hover:text-amber-600 transition cursor-pointer">
                        FAQ
                    </button>
                </nav>

                <!-- PRZYCISKI CTA DESKTOP -->
                <div class="hidden lg:flex items-center gap-2.5">
                    <button
                        type="button"
                        @click="openDemo('/dashboard', 'admin')"
                        class="inline-flex px-4 py-3 bg-slate-900 hover:bg-slate-800 text-white font-black rounded-xl text-xs uppercase tracking-wider transition items-center space-x-2 cursor-pointer"
                    >
                        <Sparkles class="w-4 h-4 text-amber-400" />
                        <span>Zobacz Demo</span>
                    </button>

                    <Link :href="route('central.register')" class="px-6 py-3 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black rounded-xl text-xs uppercase tracking-wider transition shadow-md shadow-amber-500/20 flex items-center space-x-2">
                        <span>Wypróbuj 14 dni za darmo</span>
                        <ArrowRight class="w-4 h-4" />
                    </Link>
                </div>

                <!-- PRZYCISK HAMBURGERA MOBILE -->
                <button
                    type="button"
                    @click="isMobileMenuOpen = !isMobileMenuOpen"
                    :aria-expanded="isMobileMenuOpen"
                    aria-label="Otwórz lub zamknij menu nawigacji"
                    class="lg:hidden p-2.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-900 transition cursor-pointer"
                >
                    <X v-if="isMobileMenuOpen" class="w-6 h-6" />
                    <Menu v-else class="w-6 h-6" />
                </button>
            </div>

            <!-- ROZWIJANE MENU MOBILNE -->
            <div
                v-if="isMobileMenuOpen"
                class="lg:hidden border-t border-slate-200 bg-white px-6 py-5 space-y-4 shadow-xl"
            >
                <nav class="flex flex-col space-y-1 text-xs font-bold uppercase tracking-wider text-slate-700">
                    <button
                        type="button"
                        @click="scrollToSection('dlaczego-ingastro')"
                        class="w-full text-left py-2.5 px-3 rounded-xl hover:bg-slate-100 hover:text-amber-600 transition cursor-pointer"
                    >
                        Kalkulator Oszczędności
                    </button>
                    <button
                        type="button"
                        @click="scrollToSection('sprzet')"
                        class="w-full text-left py-2.5 px-3 rounded-xl hover:bg-slate-100 hover:text-amber-600 transition cursor-pointer"
                    >
                        Sprzęt & Fiskalizacja
                    </button>
                    <button
                        type="button"
                        @click="scrollToSection('kalkulator')"
                        class="w-full text-left py-2.5 px-3 rounded-xl hover:bg-slate-100 hover:text-amber-600 transition cursor-pointer"
                    >
                        Cennik Modułów
                    </button>
                    <button
                        type="button"
                        @click="scrollToSection('moduly')"
                        class="w-full text-left py-2.5 px-3 rounded-xl hover:bg-slate-100 hover:text-amber-600 transition cursor-pointer"
                    >
                        Moduły
                    </button>
                    <button
                        type="button"
                        @click="scrollToSection('faq')"
                        class="w-full text-left py-2.5 px-3 rounded-xl hover:bg-slate-100 hover:text-amber-600 transition cursor-pointer"
                    >
                        FAQ
                    </button>
                </nav>

                <div class="pt-3 border-t border-slate-200 flex flex-col gap-2.5">
                    <button
                        type="button"
                        @click="openDemo('/dashboard', 'admin')"
                        class="w-full px-4 py-3.5 bg-slate-900 hover:bg-slate-800 text-white font-black rounded-xl text-xs uppercase tracking-wider transition flex items-center justify-center space-x-2 cursor-pointer"
                    >
                        <Sparkles class="w-4 h-4 text-amber-400" />
                        <span>Zobacz Demo</span>
                    </button>

                    <Link
                        :href="route('central.register')"
                        @click="isMobileMenuOpen = false"
                        class="w-full px-5 py-3.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black rounded-xl text-xs uppercase tracking-wider transition shadow-md shadow-amber-500/20 flex items-center justify-center space-x-2"
                    >
                        <span>Wypróbuj 14 dni za darmo</span>
                        <ArrowRight class="w-4 h-4" />
                    </Link>
                </div>
            </div>
        </header>

        <!-- HERO SECTION Z GRAFIKĄ GASTRONOMICZNĄ -->
        <section class="max-w-7xl mx-auto px-6 pt-12 pb-12">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-12 items-center">
                
                <!-- LEWA STRONA: TEKST -->
                <div class="lg:col-span-7 space-y-6 text-left">
                    <div class="inline-flex items-center space-x-2 px-4 py-2 rounded-full bg-amber-100 border border-amber-300 text-amber-900 text-xs font-bold uppercase tracking-wider">
                        <Sparkles class="w-4 h-4 text-amber-600" />
                        <span>System stworzony dla każdego lokalu gastronomicznego</span>
                    </div>

                    <h1 class="text-4xl sm:text-6xl font-black text-slate-900 leading-[1.1] tracking-tight">
                        Nowoczesny system dla lokali gastronomicznych. <br />
                        <span class="text-amber-600">
                            Płacisz tylko za wybrane moduły.
                        </span>
                    </h1>

                    <p class="text-slate-600 text-lg sm:text-xl leading-relaxed">
                        Niezależnie czy prowadzisz popularny punkt z kebabem, lokalną pizzerię, burgerownię czy sieć restauracji – skomponuj idealny zestaw narzędzi bez płacenia prowizji od sprzedaży.
                    </p>

                    <div class="pt-2 flex flex-col sm:flex-row items-stretch sm:items-center gap-4">
                        <Link :href="route('central.register')" class="px-8 py-4 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black rounded-2xl text-base uppercase tracking-wider transition shadow-lg shadow-amber-500/20 flex items-center justify-center space-x-3">
                            <span>Załóż darmowe konto (14 Dni Trial)</span>
                            <ArrowRight class="w-5 h-5" />
                        </Link>
                    </div>

                    <div class="pt-4 flex flex-wrap items-center gap-6 text-xs font-bold text-slate-600 uppercase tracking-wider">
                        <span class="flex items-center"><ShieldCheck class="w-5 h-5 text-emerald-600 mr-2" /> Bez karty przy rejestracji</span>
                        <span class="flex items-center"><Zap class="w-5 h-5 text-amber-600 mr-2" /> Konfiguracja w 5 minut</span>
                        <span class="flex items-center"><CheckCircle2 class="w-5 h-5 text-emerald-600 mr-2" /> 0% prowizji od obrotu</span>
                    </div>
                </div>

                <!-- PRAWA STRONA: ZDJĘCIE HERO GASTRONOMII -->
                <div class="lg:col-span-5 relative">
                    <div class="relative mx-auto rounded-3xl overflow-hidden shadow-2xl border-4 border-white bg-slate-100">
                        <img 
                            :src="'/images/hero-ingastro.webp'" 
                            alt="System POS i KDS dla Gastronomii" 
                            fetchpriority="high"
                            class="w-full h-80 sm:h-96 object-cover"
                        />
                        <div class="absolute bottom-0 inset-x-0 bg-gradient-to-t from-slate-950/80 via-slate-950/40 to-transparent p-6 text-white">
                            <span class="text-xs font-bold uppercase tracking-wider text-amber-400">Terminal POS & Ekran Kuchni</span>
                            <h3 class="text-lg font-bold">Pełna kontrola nad czasem wydawania dań</h3>
                        </div>
                    </div>
                </div>

            </div>
        </section>

        <!-- INTERAKTYWNE KONTO DEMO BEZ REJESTRACJI (WSZYSTKIE STANOWISKA) -->
        <section class="max-w-7xl mx-auto px-6 pb-14">
            <div class="bg-white border-2 border-amber-400/80 rounded-3xl p-6 sm:p-8 shadow-xl space-y-5">
                <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                    <div class="space-y-1">
                        <span class="inline-flex items-center gap-1.5 text-[11px] font-black uppercase tracking-wider text-amber-600">
                            <Sparkles class="w-4 h-4" />
                            <span>Interaktywne Demo Live — wybierz stanowisko w lokalu</span>
                        </span>
                        <h3 class="text-xl sm:text-2xl font-black text-slate-900">
                            Przeklikaj system na żywo w 1 kliknięcie
                        </h3>
                    </div>
                    <p class="text-xs sm:text-sm text-slate-600 max-w-xl">
                        Otwórz przykładowy lokal z perspektywy dowolnego pracownika lub klienta. Złóż zamówienie w sklepie i obserwuj jego drogę przez POS, Kuchnię (KDS) aż do Kuriera.
                    </p>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-2.5">
                    <button
                        type="button"
                        @click="openDemo('/', 'guest')"
                        class="px-3.5 py-3 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black rounded-xl text-xs uppercase tracking-wider transition flex items-center justify-center gap-2 shadow-md cursor-pointer"
                    >
                        <Utensils class="w-4 h-4 shrink-0" />
                        <span>Sklep Online</span>
                    </button>

                    <button
                        type="button"
                        @click="openDemo('/pos', 'staff')"
                        class="px-3.5 py-3 bg-slate-900 hover:bg-slate-800 text-white font-black rounded-xl text-xs uppercase tracking-wider transition flex items-center justify-center gap-2 shadow-md cursor-pointer"
                    >
                        <ShoppingCart class="w-4 h-4 text-amber-400 shrink-0" />
                        <span>Kelner (POS)</span>
                    </button>

                    <button
                        type="button"
                        @click="openDemo('/kds', 'chef')"
                        class="px-3.5 py-3 bg-slate-900 hover:bg-slate-800 text-white font-black rounded-xl text-xs uppercase tracking-wider transition flex items-center justify-center gap-2 shadow-md cursor-pointer"
                    >
                        <ChefHat class="w-4 h-4 text-amber-400 shrink-0" />
                        <span>Kucharz (KDS)</span>
                    </button>

                    <button
                        type="button"
                        @click="openDemo('/driver/dashboard', 'driver')"
                        class="px-3.5 py-3 bg-slate-900 hover:bg-slate-800 text-white font-black rounded-xl text-xs uppercase tracking-wider transition flex items-center justify-center gap-2 shadow-md cursor-pointer"
                    >
                        <Truck class="w-4 h-4 text-emerald-400 shrink-0" />
                        <span>Kurier</span>
                    </button>

                    <button
                        type="button"
                        @click="openDemo('/manager/dashboard', 'manager')"
                        class="px-3.5 py-3 bg-slate-100 hover:bg-slate-200 text-slate-900 border border-slate-300 font-black rounded-xl text-xs uppercase tracking-wider transition flex items-center justify-center gap-2 cursor-pointer"
                    >
                        <BarChart3 class="w-4 h-4 text-amber-600 shrink-0" />
                        <span>Manager (BI)</span>
                    </button>

                    <button
                        type="button"
                        @click="openDemo('/dashboard', 'admin')"
                        class="px-3.5 py-3 bg-slate-100 hover:bg-slate-200 text-slate-900 border border-slate-300 font-black rounded-xl text-xs uppercase tracking-wider transition flex items-center justify-center gap-2 cursor-pointer"
                    >
                        <ShieldCheck class="w-4 h-4 text-amber-600 shrink-0" />
                        <span>Admin / ERP</span>
                    </button>
                </div>
            </div>
        </section>

        <!-- TYPY LOKALI W POLSCE -->
        <section class="bg-white py-16 border-y border-slate-200">
            <div class="max-w-7xl mx-auto px-6 space-y-10">
                <div class="text-center space-y-2">
                    <h2 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Obsługujemy każdy rodzaj lokalu gastronomicznego</h2>
                    <p class="text-slate-600 text-sm sm:text-base">Od szybkich dań na wynos po pełnowymiarową obsługę kelnerską</p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    <div v-for="venue in venueTypes" :key="venue.name" class="p-6 bg-slate-50 rounded-2xl border border-slate-200/80 hover:border-amber-400 transition-all space-y-3 shadow-sm">
                        <div class="p-3 bg-amber-500/10 text-amber-600 rounded-xl w-max">
                            <component :is="venue.icon" class="w-6 h-6" />
                        </div>
                        <h3 class="text-base font-bold text-slate-900 uppercase tracking-wider">{{ venue.name }}</h3>
                        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">{{ venue.desc }}</p>
                    </div>
                </div>
            </div>
        </section>

        <!-- INTERAKTYWNY KALKULATOR OSZCZĘDNOŚCI (PORTALE VS WŁASNY SKLEP INGASTRO) -->
        <section id="dlaczego-ingastro" class="max-w-7xl mx-auto px-6 pt-16 scroll-mt-20">
            <div class="bg-slate-900 text-white rounded-3xl p-8 sm:p-12 shadow-2xl border border-slate-800 grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
                <div class="lg:col-span-6 space-y-6">
                    <div class="inline-flex items-center space-x-2 px-3.5 py-1.5 rounded-full bg-emerald-500/15 border border-emerald-500/30 text-emerald-400 text-xs font-bold uppercase tracking-wider">
                        <TrendingUp class="w-4 h-4" />
                        <span>Interaktywny Kalkulator Oszczędności</span>
                    </div>

                    <h2 class="text-2xl sm:text-4xl font-black leading-tight">
                        Policz, ile oddajesz portalom za dowozy
                    </h2>

                    <p class="text-slate-300 text-sm sm:text-base leading-relaxed">
                        Przesuń suwaki i sprawdź, ile gotówki zostaje w kasie Twojego lokalu, gdy stali klienci zamawiają bezpośrednio przez Twój własny sklep InGastro (0% prowizji).
                    </p>

                    <!-- Suwak 1: Miesięczny obrót z dowozów -->
                    <div class="space-y-2 pt-1">
                        <div class="flex justify-between text-sm">
                            <span class="text-slate-300 font-semibold">Miesięczna sprzedaż online / dowozy:</span>
                            <span class="text-amber-400 font-mono font-black text-base">
                                {{ formatPln(monthlyDeliveryRevenue) }}
                            </span>
                        </div>
                        <input
                            v-model.number="monthlyDeliveryRevenue"
                            type="range"
                            min="5000"
                            max="150000"
                            step="2500"
                            class="w-full accent-amber-500 cursor-pointer"
                        />
                        <div class="flex justify-between text-[11px] text-slate-500 font-mono">
                            <span>5 000 zł</span>
                            <span>75 000 zł</span>
                            <span>150 000 zł</span>
                        </div>
                    </div>

                    <!-- Suwak 2: Prowizja portalu -->
                    <div class="space-y-2">
                        <div class="flex justify-between text-sm">
                            <span class="text-slate-300 font-semibold">Średnia prowizja portali pośredniczących:</span>
                            <span class="text-red-400 font-mono font-black text-base">
                                {{ portalCommissionPercent }}%
                            </span>
                        </div>
                        <input
                            v-model.number="portalCommissionPercent"
                            type="range"
                            min="15"
                            max="35"
                            step="1"
                            class="w-full accent-amber-500 cursor-pointer"
                        />
                        <div class="flex justify-between text-[11px] text-slate-500 font-mono">
                            <span>15%</span>
                            <span>25%</span>
                            <span>35%</span>
                        </div>
                    </div>
                </div>

                <div class="lg:col-span-6 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div class="bg-slate-950/90 border border-red-500/30 rounded-2xl p-6 space-y-2.5">
                            <span class="text-[10px] font-black uppercase tracking-wider text-red-400 bg-red-500/10 px-2.5 py-1 rounded">
                                Prowizja portali ({{ portalCommissionPercent }}%)
                            </span>
                            <div class="text-xs text-slate-400 pt-1">Koszt miesięczny przy tym obrocie:</div>
                            <div class="text-3xl font-black font-mono text-red-400 line-through">
                                -{{ formatPln(monthlyPortalCost) }}
                            </div>
                            <p class="text-xs text-slate-400 leading-relaxed">
                                Tyle znika z Twojej marży każdego miesiąca na rzecz pośredników.
                            </p>
                        </div>

                        <div class="bg-emerald-950/40 border-2 border-emerald-500/50 rounded-2xl p-6 space-y-2.5">
                            <span class="text-[10px] font-black uppercase tracking-wider text-emerald-400 bg-emerald-500/15 px-2.5 py-1 rounded">
                                InGastro (POS + Sklep + KDS)
                            </span>
                            <div class="text-xs text-slate-300 pt-1">Stały abonament (0% prowizji):</div>
                            <div class="text-3xl font-black font-mono text-emerald-400">
                                {{ formatPln(ingastroComparisonPlanCost) }}
                            </div>
                            <p class="text-xs text-slate-300 leading-relaxed">
                                Niezależnie od tego, czy sprzedasz za 10 tys., czy za 150 tys. zł.
                            </p>
                        </div>
                    </div>

                    <div class="bg-slate-950 border border-amber-500/40 rounded-2xl p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                        <div>
                            <div class="text-[11px] font-black uppercase tracking-wider text-emerald-400">
                                Zostaje w Twojej kieszeni rocznie:
                            </div>
                            <div class="text-3xl sm:text-4xl font-black font-mono text-white mt-0.5">
                                +{{ formatPln(yearlySavings) }}
                            </div>
                            <div class="text-xs text-slate-400 mt-1">
                                Czyli <strong class="text-emerald-400 font-mono">+{{ formatPln(monthlySavings) }}</strong> czystego zysku więcej co miesiąc.
                            </div>
                        </div>

                        <button
                            type="button"
                            @click="openDemo('/', 'guest')"
                            class="px-5 py-3.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black rounded-xl text-xs uppercase tracking-wider transition shadow-lg shrink-0 cursor-pointer"
                        >
                            Zobacz sklep demo
                        </button>
                    </div>
                </div>
            </div>
        </section>

        <!-- PODGLĄD SYSTEMU DLA KAŻDEGO LOKALU GASTRONOMICZNEGO -->
        <section class="max-w-7xl mx-auto px-6 py-12 space-y-12">
            <div class="bg-gradient-to-br from-amber-500 to-amber-600 rounded-3xl p-8 sm:p-12 text-slate-950 shadow-xl grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
                <div class="lg:col-span-7 space-y-4">
                    <div class="inline-flex items-center space-x-1.5 px-3 py-1 bg-slate-950/10 rounded-full text-slate-950 text-xs font-extrabold uppercase tracking-wider">
                        <Utensils class="w-4 h-4 fill-current" />
                        <span>Dedykowane funkcje dla każdego lokalu gastronomicznego</span>
                    </div>
                    <h2 class="text-3xl sm:text-4xl font-black leading-tight">Błyskawiczna obsługa i wygoda pracy całego zespołu</h2>
                    <p class="text-slate-950/80 text-base sm:text-lg leading-relaxed">
                        Niezależnie od charakteru Twojej gastronomii, nasz system adaptuje się do Twoich potrzeb. Wymagasz szybkich modyfikatorów sosów i mięs w kebabie? Obsługujesz stoliki kodami QR i dzielisz pizzę na pół? A może zarządzasz własną flotą kurierów? InGastro usprawnia pracę od przyjęcia zamówienia aż po wydanie, fiskalizację i rozliczenie.
                    </p>
                    <ul class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs font-bold uppercase tracking-wider pt-2">
                        <li class="flex items-center"><Check class="w-4 h-4 mr-2 text-slate-950 stroke-[3]" /> Szybkie modyfikatory dań i składników</li>
                        <li class="flex items-center"><Check class="w-4 h-4 mr-2 text-slate-950 stroke-[3]" /> Zamawianie przy stoliku przez QR Menu</li>
                        <li class="flex items-center"><Check class="w-4 h-4 mr-2 text-slate-950 stroke-[3]" /> Bony na ekrany KDS i integracja Pyszne.pl</li>
                        <li class="flex items-center"><Check class="w-4 h-4 mr-2 text-slate-950 stroke-[3]" /> Własna domena WWW (White-Label URL)</li>
                    </ul>
                </div>

                <div class="lg:col-span-5">
                    <img 
                        :src="'/images/restaurant.webp'" 
                        alt="Restauracja obsługa gastronomiczna"
                        fetchpriority="high"
                        class="rounded-2xl shadow-2xl border-4 border-white/40 object-cover h-64 sm:h-80 w-full"
                    />
                </div>
            </div>
        </section>

        <!-- WYMAGANIA SPRZĘTOWE I FISKALIZACJA -->
        <section id="sprzet" class="bg-white py-16 border-y border-slate-200 scroll-mt-20">
            <div class="max-w-7xl mx-auto px-6 space-y-10">
                <div class="text-center space-y-2 max-w-3xl mx-auto">
                    <span class="text-xs font-black uppercase tracking-wider text-amber-600">Zero kosztów zakupu drogich terminali</span>
                    <h2 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">
                        Działa na sprzęcie, który już masz w lokalu
                    </h2>
                    <p class="text-slate-600 text-sm sm:text-base">
                        Nie zmuszamy Cię do zakupu zamkniętych terminali za kilka tysięcy złotych. Uruchomisz InGastro w kilka minut na dowolnym urządzeniu z przeglądarką.
                    </p>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                    <div class="p-6 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                        <div class="p-3 rounded-xl bg-amber-500/10 text-amber-600 w-max">
                            <TabletSmartphone class="w-6 h-6" />
                        </div>
                        <h3 class="text-base font-black text-slate-900 uppercase tracking-wide">Dowolne urządzenia (PWA)</h3>
                        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                            Kasa POS działa na laptopie, terminalu dotykowym Windows lub tablecie (iPad / Android). Ekran kuchni KDS uruchomisz na zwykłym monitorze lub telewizorze, a aplikację kuriera na dowolnym smartfonie.
                        </p>
                    </div>

                    <div class="p-6 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                        <div class="p-3 rounded-xl bg-amber-500/10 text-amber-600 w-max">
                            <Receipt class="w-6 h-6" />
                        </div>
                        <h3 class="text-base font-black text-slate-900 uppercase tracking-wide">Drukarki fiskalne i e-Paragony</h3>
                        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                            Pełne wsparcie dla popularnych drukarek fiskalnych <strong>Posnet, Novitus oraz Elzab</strong> (przez lokalny mostek LAN/USB), kas wirtualnych oraz szybkiego nabijania NIP nabywcy na paragonie.
                        </p>
                    </div>

                    <div class="p-6 rounded-2xl bg-slate-50 border border-slate-200 space-y-3">
                        <div class="p-3 rounded-xl bg-amber-500/10 text-amber-600 w-max">
                            <Wifi class="w-6 h-6" />
                        </div>
                        <h3 class="text-base font-black text-slate-900 uppercase tracking-wide">Praca na żywo & Tryb „Tabaka”</h3>
                        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
                            Zamówienia pojawiają się na kuchni w czasie rzeczywistym bez odświeżania strony. Gdy w lokalu zrobi się tłoczno, jednym kliknięciem na POS lub KDS wstrzymasz zamówienia online na 30–120 minut.
                        </p>
                    </div>
                </div>
            </div>
        </section>

        <!-- JAK TO DZIAŁA - 3 KROKI DO STARTU -->
        <section class="max-w-7xl mx-auto px-6 py-16 space-y-10">
            <div class="text-center space-y-2">
                <span class="text-xs font-black uppercase tracking-wider text-amber-600">Szybkie wdrożenie</span>
                <h2 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Od rejestracji do pierwszego zamówienia w 3 krokach</h2>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <div v-for="item in onboardingSteps" :key="item.step" class="bg-white border border-slate-200 rounded-2xl p-6 shadow-sm space-y-3 relative">
                    <div class="text-3xl font-black font-mono text-amber-500/30">{{ item.step }}</div>
                    <h3 class="text-base font-black text-slate-900 uppercase tracking-wide">{{ item.title }}</h3>
                    <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">{{ item.desc }}</p>
                </div>
            </div>
        </section>

        <!-- KALKULATOR MODUŁOWY (INTERAKTYWNY DLA KLIENTA) -->
        <section id="kalkulator" class="max-w-6xl mx-auto px-6 py-8 scroll-mt-20">
            <div class="bg-white border border-slate-200 rounded-3xl p-8 sm:p-10 shadow-xl space-y-8">
                <div class="text-center space-y-2">
                    <h2 class="text-2xl sm:text-3xl font-black text-slate-900 flex items-center justify-center space-x-2">
                        <Calculator class="w-7 h-7 text-amber-500" />
                        <span>Kalkulator Zestawu Modułowego</span>
                    </h2>
                    <p class="text-slate-600 text-sm">Wybierz moduły potrzebne w Twoim lokalu i sprawdź miesięczną kwotę abonamentu:</p>
                </div>

                <!-- SIATKA MODUŁÓW -->
                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    <div 
                        v-for="mod in modules" 
                        :key="mod.key"
                        @click="toggleModule(mod.key)"
                        :class="[
                            'p-5 rounded-2xl border-2 transition-all space-y-3 relative',
                            mod.key === 'pos' ? 'cursor-default' : 'cursor-pointer',
                            selectedKeys.includes(mod.key)
                                ? 'bg-amber-500/10 border-amber-500 shadow-md'
                                : 'bg-slate-50 border-slate-200 hover:border-slate-300 opacity-70'
                        ]"
                    >
                        <div class="flex items-center justify-between">
                            <div class="p-2.5 rounded-xl bg-white border border-slate-200 text-amber-600">
                                <component :is="mod.icon" class="w-5 h-5" />
                            </div>
                            <span class="text-base font-black font-mono text-amber-600">+{{ mod.price }} zł <span class="text-xs text-slate-500 font-sans font-normal">/ mies.</span></span>
                        </div>

                        <div>
                            <h3 class="text-base font-bold text-slate-900 flex items-center flex-wrap gap-2">
                                {{ mod.name }}
                                <span v-if="mod.key === 'pos'" class="text-[9px] bg-amber-500 text-slate-950 px-2 py-0.5 rounded-sm uppercase tracking-wider font-black">
                                    Rdzeń Systemu
                                </span>
                                <span v-if="mod.key === 'qr_ordering'" class="text-[9px] bg-slate-200 text-slate-700 px-2 py-0.5 rounded-sm uppercase tracking-wider font-bold">
                                    Wymaga Sklepu
                                </span>
                            </h3>
                            <p class="text-xs text-slate-600 mt-1.5 leading-relaxed">{{ mod.desc }}</p>
                        </div>
                    </div>

                    <!-- 12. KAFELEK: NOWE MODUŁY W PRZYGOTOWANIU -->
                    <div class="p-5 rounded-2xl border-2 border-dashed border-slate-300 bg-gradient-to-br from-slate-50 via-white to-amber-50/50 flex flex-col justify-between space-y-3 relative select-none">
                        <div class="space-y-3">
                            <div class="flex items-center justify-between">
                                <div class="p-2.5 rounded-xl bg-amber-500/10 border border-amber-500/20 text-amber-600">
                                    <Rocket class="w-5 h-5" />
                                </div>
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[10px] font-black uppercase tracking-wider bg-amber-100 text-amber-800 border border-amber-300/70">
                                    <Sparkles class="w-3 h-3 text-amber-600" />
                                    <span>Już wkrótce</span>
                                </span>
                            </div>

                            <div>
                                <h3 class="text-base font-bold text-slate-900">
                                    Nowe moduły w przygotowaniu
                                </h3>
                                <p class="text-xs text-slate-600 mt-1.5 leading-relaxed">
                                    Stale rozwijamy InGastro razem z właścicielami lokali. Wkrótce udostępnimy m.in. rezerwacje stolików online, integracje z kolejnymi portalami oraz asystenta analityki AI.
                                </p>
                            </div>
                        </div>

                        <div class="pt-2 border-t border-slate-200/70 flex items-center justify-between text-[11px] font-bold text-slate-500">
                            <span>Masz pomysł na funkcję?</span>
                            <a href="mailto:kontakt@ingastro.pl" class="text-amber-600 hover:text-amber-700 underline">
                                Napisz do nas
                            </a>
                        </div>
                    </div>
                </div>

                <!-- PODSUMOWANIE KALKULATORA -->
                <div class="bg-slate-900 text-white p-6 sm:p-8 rounded-2xl flex flex-col sm:flex-row items-center justify-between gap-6">
                    <div>
                        <div class="text-xs text-slate-400 font-bold uppercase tracking-wider">Szacowany abonament miesięczny:</div>
                        <div class="text-3xl sm:text-4xl font-black font-mono text-amber-400 mt-1">
                            {{ calculatedTotal }} <span class="text-base text-slate-400 font-sans font-normal">zł / mies. netto</span>
                        </div>
                        <div class="text-xs text-emerald-400 font-bold mt-1">0 zł prowizji od sprzedaży. Wybrane moduły aktywne w 14-dniowym trialu.</div>
                    </div>

                    <Link :href="route('central.register')" class="w-full sm:w-auto px-8 py-4 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black rounded-xl text-sm uppercase tracking-wider transition shadow-lg shadow-amber-500/20 text-center">
                        Rozpocznij darmowy test
                    </Link>
                </div>
            </div>
        </section>

        <!-- INTERAKTYWNY PODGLĄD MODUŁÓW SYSTEMU -->
        <section id="moduly" class="max-w-7xl mx-auto px-6 py-16 space-y-12 scroll-mt-20">
            <div class="text-center space-y-3">
                <div class="inline-flex items-center space-x-2 px-3.5 py-1.5 rounded-full bg-amber-100 border border-amber-300 text-amber-900 text-xs font-bold uppercase tracking-wider">
                    <Layers class="w-4 h-4 text-amber-600" />
                    <span>Przegląd funkcji i ekranów</span>
                </div>
                <h2 class="text-3xl sm:text-4xl font-black text-slate-900 tracking-tight">Zobacz, jak poszczególne moduły pracują w praktyce</h2>
                <p class="text-slate-600 text-base max-w-2xl mx-auto">Kliknij w wybrany moduł poniżej, aby poznać jego szczegółowe możliwości i zobaczyć podgląd interfejsu:</p>
            </div>

            <!-- PRZYCISKI ZAKŁADEK MODUŁÓW -->
            <div class="flex flex-wrap justify-center gap-2 border-b border-slate-200 pb-4">
                <button 
                    v-for="preview in modulePreviews" 
                    :key="preview.key"
                    @click="activePreviewModule = preview.key"
                    :class="[
                        'px-4 py-2.5 rounded-2xl text-xs font-bold uppercase tracking-wider transition flex items-center space-x-2 cursor-pointer',
                        activePreviewModule === preview.key
                            ? 'bg-amber-500 text-slate-950 shadow-md shadow-amber-500/20'
                            : 'bg-white text-slate-600 border border-slate-200 hover:bg-slate-100'
                    ]"
                >
                    <component :is="modules.find(m => m.key === preview.key)?.icon || Utensils" class="w-4 h-4" />
                    <span>{{ preview.title.split('&')[0].split('(')[0].trim() }}</span>
                </button>
            </div>

            <!-- KARTA DEDYKOWANA DLA AKTYWNEGO PODGLĄDU -->
            <div class="bg-white border border-slate-200 rounded-3xl p-8 sm:p-12 shadow-xl grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
                <div class="lg:col-span-6 space-y-6">
                    <span class="px-3 py-1 rounded-md bg-amber-100 text-amber-900 text-xs font-black uppercase tracking-wider">
                        {{ currentPreview.badge }}
                    </span>

                    <h3 class="text-2xl sm:text-3xl font-black text-slate-900 leading-tight">
                        {{ currentPreview.title }}
                    </h3>

                    <p class="text-amber-600 font-bold text-sm sm:text-base">
                        {{ currentPreview.tagline }}
                    </p>

                    <p class="text-slate-600 text-sm sm:text-base leading-relaxed">
                        {{ currentPreview.description }}
                    </p>

                    <ul class="space-y-2.5 pt-2">
                        <li v-for="(bullet, idx) in currentPreview.bullets" :key="idx" class="flex items-start text-xs sm:text-sm font-bold text-slate-800">
                            <CheckCircle2 class="w-5 h-5 text-emerald-600 mr-2.5 shrink-0 mt-0.5" />
                            <span>{{ bullet }}</span>
                        </li>
                    </ul>
                </div>

                <div class="lg:col-span-6">
                    <div class="relative rounded-2xl overflow-hidden border-4 border-slate-100 shadow-2xl bg-slate-900">
                        <img 
                            :src="currentPreview.image" 
                            :alt="currentPreview.title"
                            class="w-full h-80 sm:h-96 object-cover"
                        />
                    </div>
                </div>
            </div>
        </section>

        <!-- SEKCJA FAQ -->
        <section id="faq" class="bg-white py-16 border-t border-slate-200 scroll-mt-20">
            <div class="max-w-4xl mx-auto px-6 space-y-8">
                <div class="text-center space-y-2">
                    <div class="inline-flex items-center space-x-2 px-3.5 py-1.5 rounded-full bg-amber-100 border border-amber-300 text-amber-900 text-xs font-bold uppercase tracking-wider">
                        <HelpCircle class="w-4 h-4 text-amber-600" />
                        <span>Pytania i odpowiedzi</span>
                    </div>
                    <h2 class="text-2xl sm:text-3xl font-black text-slate-900 tracking-tight">Najczęściej zadawane pytania</h2>
                    <p class="text-slate-600 text-sm">Wszystko, co warto wiedzieć przed uruchomieniem lokalu w InGastro</p>
                </div>

                <div class="space-y-3">
                    <div
                        v-for="(faq, idx) in faqs"
                        :key="idx"
                        class="border border-slate-200 rounded-2xl overflow-hidden bg-slate-50/60"
                    >
                        <button
                            type="button"
                            @click="toggleFaq(idx)"
                            class="w-full px-6 py-4 text-left flex items-center justify-between gap-4 font-bold text-sm sm:text-base text-slate-900 hover:bg-slate-100/70 transition cursor-pointer"
                        >
                            <span>{{ faq.question }}</span>
                            <ChevronDown
                                :class="openFaqIndex === idx ? 'rotate-180 text-amber-600' : 'text-slate-400'"
                                class="w-5 h-5 shrink-0 transition-transform duration-200"
                            />
                        </button>
                        <div
                            v-if="openFaqIndex === idx"
                            class="px-6 pb-5 pt-1 text-xs sm:text-sm text-slate-600 leading-relaxed border-t border-slate-200/60 bg-white"
                        >
                            {{ faq.answer }}
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- KOŃCOWE CTA -->
        <section class="max-w-7xl mx-auto px-6 py-14">
            <div class="bg-slate-900 text-white rounded-3xl p-8 sm:p-12 text-center space-y-6 shadow-2xl border border-slate-800">
                <h2 class="text-2xl sm:text-4xl font-black tracking-tight">
                    Gotowy, aby uporządkować sprzedaż w swoim lokalu?
                </h2>
                <p class="text-slate-300 text-sm sm:text-base max-w-2xl mx-auto">
                    Przetestuj pełne możliwości InGastro SaaS przez 14 dni za darmo. Bez karty kredytowej, bez umów długoterminowych i z pełnym wsparciem przy konfiguracji.
                </p>
                <div class="flex justify-center">
                    <Link :href="route('central.register')" class="px-8 py-4 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black rounded-2xl text-sm sm:text-base uppercase tracking-wider transition shadow-lg shadow-amber-500/20 inline-flex items-center space-x-3">
                        <span>Załóż darmowe konto teraz</span>
                        <ArrowRight class="w-5 h-5" />
                    </Link>
                </div>
            </div>
        </section>

        <!-- ROZBUDOWANA STOPKA -->
        <footer class="bg-white border-t border-slate-200 py-12 text-slate-600">
            <div class="max-w-7xl mx-auto px-6 grid grid-cols-1 md:grid-cols-3 gap-8 pb-8 border-b border-slate-200">
                <div class="space-y-3">
                    <div class="flex items-center space-x-2.5">
                        <div class="p-2 bg-amber-500 rounded-xl text-slate-950 font-black">
                            <Utensils class="w-5 h-5" />
                        </div>
                        <span class="text-xl font-black text-slate-900 tracking-tight">InGastro <span class="text-amber-500">SaaS</span></span>
                    </div>
                    <p class="text-xs text-slate-500 leading-relaxed">
                        Modułowy system POS, KDS, E-Commerce i ERP stworzony dla nowoczesnej gastronomii w Polsce.
                    </p>
                </div>

                <div class="space-y-2 text-xs">
                    <h4 class="font-black uppercase tracking-wider text-slate-900">Nawigacja</h4>
                    <ul class="space-y-1.5 text-slate-500">
                        <li><button type="button" @click="scrollToSection('dlaczego-ingastro')" class="hover:text-amber-600 cursor-pointer">Kalkulator oszczędności (0% prowizji)</button></li>
                        <li><button type="button" @click="scrollToSection('sprzet')" class="hover:text-amber-600 cursor-pointer">Wymagania sprzętowe i fiskalizacja</button></li>
                        <li><button type="button" @click="scrollToSection('kalkulator')" class="hover:text-amber-600 cursor-pointer">Kalkulator zestawu modułowego</button></li>
                        <li><button type="button" @click="scrollToSection('faq')" class="hover:text-amber-600 cursor-pointer">Najczęściej zadawane pytania (FAQ)</button></li>
                    </ul>
                </div>

                <div class="space-y-2 text-xs">
                    <h4 class="font-black uppercase tracking-wider text-slate-900">Kontakt & Wdrożenia</h4>
                    <p class="text-slate-500">Masz pytania przed uruchomieniem lokalu? Napisz do nas:</p>
                    <a href="mailto:kontakt@ingastro.pl" class="inline-flex items-center space-x-2 font-bold text-slate-800 hover:text-amber-600 transition pt-1">
                        <Mail class="w-4 h-4 text-amber-500" />
                        <span>kontakt@ingastro.pl</span>
                    </a>
                </div>
            </div>

            <div class="max-w-7xl mx-auto px-6 pt-6 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-slate-500">
                <div>&copy; {{ new Date().getFullYear() }} InGastro. Kompleksowe rozwiązania dla gastronomii małej i dużej.</div>
                <div class="flex items-center space-x-6">
                    <button type="button" @click="legalModalType = 'terms'" class="hover:text-amber-600 underline cursor-pointer font-semibold">
                        Regulamin usługi
                    </button>
                    <button type="button" @click="legalModalType = 'privacy'" class="hover:text-amber-600 underline cursor-pointer font-semibold">
                        Polityka Prywatności (RODO)
                    </button>
                </div>
            </div>
        </footer>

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
                        <p>3. System obejmuje moduły chmurowe wspierające obsługę lokalu gastronomicznego, w tym w szczególności: POS, KDS, E-Commerce, własne domeny (White-Label URL), QR Menu, dostawy, magazyn i receptury BOM, program lojalnościowy, RCP, integracje z portalami zamówień oraz obsługę wielu lokali.</p>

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
                        <p>Serwis oraz aplikacja wykorzystują pliki cookies i pamięć lokalną przeglądarki w celu utrzymania sesji logowania, zabezpieczenia formularzy przed atakami CSRF, zapamiętania wybranych opcji w kalkulatorze cennika oraz zapisania Twojej decyzji dotyczącej zgody na pliki cookies. Ustawieniami cookies możesz zarządzać z poziomu banera na stronie oraz w ustawieniach swojej przeglądarki internetowej.</p>
                    </template>
                </div>

                <div class="pt-4 border-t border-slate-200 mt-4 flex justify-end">
                    <button
                        type="button"
                        @click="legalModalType = null"
                        class="px-5 py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black rounded-xl text-xs uppercase tracking-wider transition cursor-pointer"
                    >
                        Zamknij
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