<script setup>
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import {
    CheckCircle2, Clock, XCircle, ChefHat, Truck, PackageCheck,
    CreditCard, RefreshCw, Phone, MapPin, ArrowLeft, Loader2,
    AlertTriangle, Receipt, UtensilsCrossed
} from 'lucide-vue-next';

const props = defineProps({
    order: { type: Object, required: true },
    restaurantName: { type: String, default: 'Nasz Lokal' },
    restaurantPhone: { type: String, default: '' },
});

const page = usePage();

// Motyw (spójny z Shop/Index.vue i Shop/Menu.vue)
const userThemeOverride = ref(
    typeof window !== 'undefined' ? localStorage.getItem('shop_theme_mode') : null
);
const activeThemeMode = computed(
    () => userThemeOverride.value || page.props.storeSettings?.theme_mode || 'dark'
);
const isLight = computed(() => activeThemeMode.value === 'light');

// Stan odświeżania i ponawiania płatności
const isRefreshing = ref(false);
const isRetryingPayment = ref(false);
const retryError = ref('');
const payuReturnedWithError = ref(false);
let pollTimer = null;

// Statusy płatności
const isOnlineOrder = computed(() =>
    ['payu', 'blik', 'online'].includes(props.order?.payment_method)
);

const isPaid = computed(() => props.order?.payment_status === 'opłacone');

const isPaymentCanceled = computed(() =>
    props.order?.payment_status === 'anulowane' || props.order?.status === 'anulowane'
);

const isPaymentPending = computed(() =>
    isOnlineOrder.value && !isPaid.value && !isPaymentCanceled.value
);

const isTerminalStatus = computed(() =>
    ['zrealizowane', 'dostarczone', 'anulowane'].includes(props.order?.status)
);

// Kroki realizacji zamówienia
const orderSteps = computed(() => {
    const isDelivery = props.order?.type === 'dostawa';

    return [
        {
            key: 'nowe',
            label: isPaymentPending.value ? 'Oczekuje na płatność' : 'Przyjęte',
            desc: isPaymentPending.value
                ? 'Czekamy na potwierdzenie wpłaty z PayU'
                : 'Zamówienie przekazane do lokalu',
            icon: Receipt,
        },
        {
            key: 'w_przygotowaniu',
            label: 'W kuchni',
            desc: 'Kucharz przygotowuje Twoje dania',
            icon: ChefHat,
        },
        {
            key: isDelivery ? 'w_dostawie' : 'gotowe',
            label: isDelivery ? 'W drodze' : 'Gotowe do odbioru',
            desc: isDelivery
                ? 'Kierowca jedzie pod wskazany adres'
                : 'Zamówienie czeka na odbiór',
            icon: isDelivery ? Truck : UtensilsCrossed,
        },
        {
            key: 'zrealizowane',
            label: isDelivery ? 'Dostarczone' : 'Odebrane',
            desc: 'Smacznego!',
            icon: PackageCheck,
        },
    ];
});

const activeStepIndex = computed(() => {
    const status = props.order?.status;

    if (['zrealizowane', 'dostarczone', 'wydane'].includes(status)) return 3;
    if (['w_dostawie', 'gotowe'].includes(status)) return 2;
    if (status === 'w_przygotowaniu') return 1;
    return 0;
});

// Ręczne i automatyczne odświeżanie statusu z backendu
const refreshOrder = () => {
    if (isRefreshing.value) return;
    isRefreshing.value = true;

    router.reload({
        only: ['order'],
        preserveScroll: true,
        preserveState: true,
        onFinish: () => {
            isRefreshing.value = false;
            scheduleNextPoll();
        },
    });
};

const scheduleNextPoll = () => {
    if (pollTimer) {
        clearTimeout(pollTimer);
        pollTimer = null;
    }

    if (isTerminalStatus.value) {
        return;
    }

    // Szybkie odpytywanie co 3s podczas oczekiwania na webhook PayU, później co 10s
    const delay = isPaymentPending.value ? 3000 : 10000;
    pollTimer = setTimeout(() => {
        refreshOrder();
    }, delay);
};

// Ponowienie płatności PayU dla nieopłaconego / przerwanego zamówienia
const retryPayuPayment = async () => {
    if (isRetryingPayment.value) return;
    isRetryingPayment.value = true;
    retryError.value = '';

    try {
        const response = await axios.get(route('payment.process', props.order.id));
        if (response.data?.redirect_url) {
            window.location.href = response.data.redirect_url;
        } else {
            retryError.value = 'Nie udało się wygenerować nowego linku płatności PayU.';
        }
    } catch (e) {
        retryError.value =
            e.response?.data?.error ||
            'Wystąpił błąd podczas łączenia z bramką PayU. Spróbuj ponownie.';
    } finally {
        isRetryingPayment.value = false;
    }
};

// Pomocnicze formatowanie kwot i pozycji
const formatPrice = (val) => `${Number(val || 0).toFixed(2)} zł`;

const getItemTotal = (item) => {
    if (item.total_price !== undefined && item.total_price !== null) {
        return Number(item.total_price);
    }
    const unit = Number(item.unit_price ?? item.price ?? item.variant?.price ?? 0);
    return unit * Number(item.quantity || 1);
};

const formattedDate = computed(() => {
    if (!props.order?.created_at) return '';
    return new Date(props.order.created_at).toLocaleString('pl-PL', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
    });
});

const orderTypeLabel = computed(() => {
    return matchType(props.order?.type);
});

function matchType(type) {
    if (type === 'dostawa') return 'Dostawa pod adres';
    if (type === 'wynos') return 'Odbiór osobisty (na wynos)';
    if (type === 'lokal') return `W lokalu (Stolik nr ${props.order?.table_number || '?'})`;
    return type;
}

onMounted(() => {
    if (typeof window !== 'undefined') {
        const params = new URLSearchParams(window.location.search);
        if (params.has('error')) {
            payuReturnedWithError.value = true;
        }
    }
    scheduleNextPoll();
});

onUnmounted(() => {
    if (pollTimer) {
        clearTimeout(pollTimer);
    }
});
</script>

<template>
    <Head :title="`Zamówienie #${order.id} - ${restaurantName}`" />

    <div
        :class="isLight ? 'bg-slate-50 text-slate-700' : 'bg-[#0B0F19] text-slate-300'"
        class="min-h-screen font-sans antialiased flex flex-col justify-between transition-colors duration-200"
    >
        <!-- GÓRNY PASEK NAWIGACJI -->
        <header
            :class="isLight ? 'bg-white/90 border-slate-200' : 'bg-slate-950/90 border-slate-900'"
            class="border-b backdrop-blur-md sticky top-0 z-30"
        >
            <div class="max-w-3xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
                <Link
                    :href="route('shop.index')"
                    :class="isLight ? 'text-slate-700 hover:text-red-600' : 'text-slate-300 hover:text-amber-400'"
                    class="inline-flex items-center gap-2 text-xs font-bold uppercase tracking-wider transition"
                >
                    <ArrowLeft class="w-4 h-4" />
                    <span>Wróć do menu</span>
                </Link>

                <div class="text-center">
                    <div
                        :class="isLight ? 'text-slate-900' : 'text-white'"
                        class="text-sm font-black uppercase tracking-wider"
                    >
                        {{ restaurantName }}
                    </div>
                    <div class="text-[10px] font-mono text-amber-500 font-bold">
                        Zamówienie #{{ order.id }}
                    </div>
                </div>

                <button
                    type="button"
                    @click="refreshOrder"
                    :disabled="isRefreshing"
                    :class="isLight
                        ? 'bg-slate-100 hover:bg-slate-200 text-slate-700 border-slate-200'
                        : 'bg-slate-900 hover:bg-slate-800 text-slate-300 border-slate-800'"
                    class="px-3 py-1.5 rounded-xl border text-[11px] font-bold inline-flex items-center gap-1.5 transition cursor-pointer disabled:opacity-50"
                    title="Odśwież status zamówienia"
                >
                    <RefreshCw :class="{ 'animate-spin text-amber-500': isRefreshing }" class="w-3.5 h-3.5" />
                    <span class="hidden sm:inline">Odśwież</span>
                </button>
            </div>
        </header>

        <!-- GŁÓWNA TREŚĆ -->
        <main class="flex-1 max-w-3xl w-full mx-auto px-4 sm:px-6 py-8 space-y-6">

            <!-- KARTA 1: STATUS PŁATNOŚCI -->
            <section
                v-if="isOnlineOrder"
                :class="[
                    isPaid
                        ? (isLight ? 'bg-emerald-50 border-emerald-200' : 'bg-emerald-950/30 border-emerald-500/30')
                        : isPaymentCanceled || payuReturnedWithError
                            ? (isLight ? 'bg-red-50 border-red-200' : 'bg-red-950/30 border-red-500/30')
                            : (isLight ? 'bg-amber-50 border-amber-200' : 'bg-amber-500/10 border-amber-500/30')
                ]"
                class="rounded-3xl border p-6 shadow-lg space-y-4"
            >
                <!-- WARIANT A: OPŁACONE -->
                <div v-if="isPaid" class="flex items-start gap-4">
                    <div class="p-3 rounded-2xl bg-emerald-500/20 text-emerald-500 shrink-0">
                        <CheckCircle2 class="w-7 h-7" />
                    </div>
                    <div class="space-y-1">
                        <span class="text-[10px] font-black uppercase tracking-wider text-emerald-500">
                            Płatność PayU potwierdzona
                        </span>
                        <h1
                            :class="isLight ? 'text-slate-900' : 'text-white'"
                            class="text-lg sm:text-xl font-black"
                        >
                            Dziękujemy! Twoje zamówienie zostało opłacone.
                        </h1>
                        <p :class="isLight ? 'text-slate-600' : 'text-slate-400'" class="text-xs leading-relaxed">
                            Wpłata została zaksięgowana, a Twoje zamówienie trafiło już bezpośrednio na ekran kuchni.
                        </p>
                    </div>
                </div>

                <!-- WARIANT B: PŁATNOŚĆ ANULOWANA LUB PRZERWANA -->
                <div v-else-if="isPaymentCanceled || payuReturnedWithError" class="space-y-4">
                    <div class="flex items-start gap-4">
                        <div class="p-3 rounded-2xl bg-red-500/20 text-red-500 shrink-0">
                            <XCircle class="w-7 h-7" />
                        </div>
                        <div class="space-y-1">
                            <span class="text-[10px] font-black uppercase tracking-wider text-red-500">
                                Płatność nie została ukończona
                            </span>
                            <h1
                                :class="isLight ? 'text-slate-900' : 'text-white'"
                                class="text-lg sm:text-xl font-black"
                            >
                                Transakcja w PayU została przerwana lub anulowana
                            </h1>
                            <p :class="isLight ? 'text-slate-600' : 'text-slate-400'" class="text-xs leading-relaxed">
                                Zamówienie nie trafi jeszcze na kuchnię, dopóki nie zostanie opłacone. Możesz ponowić płatność jednym kliknięciem poniżej.
                            </p>
                        </div>
                    </div>

                    <div v-if="retryError" class="text-xs text-red-500 font-semibold">
                        {{ retryError }}
                    </div>

                    <div class="flex flex-wrap items-center gap-3 pt-1">
                        <button
                            v-if="order.status !== 'anulowane'"
                            type="button"
                            @click="retryPayuPayment"
                            :disabled="isRetryingPayment"
                            class="bg-emerald-600 hover:bg-emerald-500 text-white font-bold px-6 py-3 rounded-xl text-xs uppercase tracking-wider shadow-lg inline-flex items-center gap-2 transition cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="isRetryingPayment" class="w-4 h-4 animate-spin" />
                            <CreditCard v-else class="w-4 h-4" />
                            <span>{{ isRetryingPayment ? 'Łączenie z PayU...' : 'Ponów płatność w PayU' }}</span>
                        </button>
                    </div>
                </div>

                <!-- WARIANT C: OCZEKIWANIE NA POTWIERDZENIE WEBHOOKA PAYU -->
                <div v-else class="space-y-4">
                    <div class="flex items-start gap-4">
                        <div class="p-3 rounded-2xl bg-amber-500/20 text-amber-500 shrink-0">
                            <Loader2 class="w-7 h-7 animate-spin" />
                        </div>
                        <div class="space-y-1">
                            <span class="text-[10px] font-black uppercase tracking-wider text-amber-500">
                                Weryfikacja transakcji PayU
                            </span>
                            <h1
                                :class="isLight ? 'text-slate-900' : 'text-white'"
                                class="text-lg sm:text-xl font-black"
                            >
                                Oczekujemy na potwierdzenie płatności...
                            </h1>
                            <p :class="isLight ? 'text-slate-600' : 'text-slate-400'" class="text-xs leading-relaxed">
                                Strona odświeża się automatycznie co kilka sekund. Jeśli płatność nie przeszła, możesz ją ponowić poniżej.
                            </p>
                        </div>
                    </div>

                    <div v-if="retryError" class="text-xs text-red-500 font-semibold">
                        {{ retryError }}
                    </div>

                    <div class="pt-1">
                        <button
                            type="button"
                            @click="retryPayuPayment"
                            :disabled="isRetryingPayment"
                            :class="isLight
                                ? 'bg-white border-slate-300 text-slate-800 hover:border-amber-500'
                                : 'bg-slate-900 border-slate-700 text-slate-200 hover:border-amber-500'"
                            class="border font-bold px-4 py-2 rounded-xl text-[11px] uppercase tracking-wider inline-flex items-center gap-2 transition cursor-pointer disabled:opacity-50"
                        >
                            <Loader2 v-if="isRetryingPayment" class="w-3.5 h-3.5 animate-spin" />
                            <CreditCard v-else class="w-3.5 h-3.5 text-amber-500" />
                            <span>{{ isRetryingPayment ? 'Przekierowanie...' : 'Dokończ lub ponów płatność PayU' }}</span>
                        </button>
                    </div>
                </div>
            </section>

            <!-- BANER DLA PŁATNOŚCI GOTÓWKĄ / NA MIEJSCU -->
            <section
                v-else
                :class="isLight ? 'bg-white border-slate-200' : 'bg-slate-900 border-slate-800'"
                class="rounded-3xl border p-6 shadow-lg flex items-start gap-4"
            >
                <div class="p-3 rounded-2xl bg-emerald-500/15 text-emerald-500 shrink-0">
                    <CheckCircle2 class="w-7 h-7" />
                </div>
                <div class="space-y-1">
                    <span class="text-[10px] font-black uppercase tracking-wider text-amber-500">
                        Zamówienie przyjęte
                    </span>
                    <h1
                        :class="isLight ? 'text-slate-900' : 'text-white'"
                        class="text-lg sm:text-xl font-black"
                    >
                        Dziękujemy za złożenie zamówienia #{{ order.id }}!
                    </h1>
                    <p :class="isLight ? 'text-slate-600' : 'text-slate-400'" class="text-xs">
                        Płatność przy odbiorze / na miejscu ({{ formatPrice(order.total_price) }}).
                    </p>
                </div>
            </section>

            <!-- KARTA 2: OŚ CZASU REALIZACJI ZAMÓWIENIA -->
            <section
                v-if="order.status !== 'anulowane'"
                :class="isLight ? 'bg-white border-slate-200' : 'bg-slate-900 border-slate-800'"
                class="rounded-3xl border p-6 shadow-lg space-y-5"
            >
                <div class="flex items-center justify-between">
                    <h2
                        :class="isLight ? 'text-slate-900' : 'text-white'"
                        class="text-xs font-black uppercase tracking-wider flex items-center gap-2"
                    >
                        <Clock class="w-4 h-4 text-amber-500" />
                        <span>Postęp realizacji</span>
                    </h2>

                    <span
                        v-if="!isTerminalStatus"
                        class="text-[10px] font-semibold text-emerald-500 flex items-center gap-1.5"
                    >
                        <span class="w-2 h-2 rounded-full bg-emerald-500 animate-ping"></span>
                        <span>Aktualizacja na żywo</span>
                    </span>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div
                        v-for="(step, idx) in orderSteps"
                        :key="step.key"
                        :class="[
                            idx < activeStepIndex
                                ? (isLight ? 'bg-emerald-50 border-emerald-200 text-emerald-800' : 'bg-emerald-500/10 border-emerald-500/30 text-emerald-400')
                                : idx === activeStepIndex
                                    ? (isLight ? 'bg-amber-50 border-amber-400 text-slate-900 shadow-sm' : 'bg-amber-500/15 border-amber-500 text-white shadow-md')
                                    : (isLight ? 'bg-slate-50 border-slate-200 text-slate-400 opacity-60' : 'bg-[#0B0F19] border-slate-800 text-slate-500 opacity-60')
                        ]"
                        class="p-3.5 rounded-2xl border transition-all space-y-1.5"
                    >
                        <div class="flex items-center justify-between">
                            <component
                                :is="step.icon"
                                :class="idx <= activeStepIndex ? 'text-amber-500' : 'text-slate-500'"
                                class="w-4 h-4"
                            />
                            <span class="text-[10px] font-mono font-bold">0{{ idx + 1 }}</span>
                        </div>
                        <div class="text-xs font-bold leading-tight">{{ step.label }}</div>
                        <div class="text-[10px] leading-snug opacity-80">{{ step.desc }}</div>
                    </div>
                </div>
            </section>

            <!-- BANER GDY CAŁE ZAMÓWIENIE ANULOWANE -->
            <section
                v-else
                :class="isLight ? 'bg-red-50 border-red-200 text-red-700' : 'bg-red-950/40 border-red-500/30 text-red-400'"
                class="rounded-3xl border p-5 flex items-center gap-3 text-xs font-bold"
            >
                <AlertTriangle class="w-5 h-5 shrink-0" />
                <span>To zamówienie zostało anulowane. W razie pytań skontaktuj się z lokalem.</span>
            </section>

            <!-- KARTA 3: SZCZEGÓŁY ZAMÓWIENIA I POZYCJE -->
            <section
                :class="isLight ? 'bg-white border-slate-200' : 'bg-slate-900 border-slate-800'"
                class="rounded-3xl border p-6 shadow-lg space-y-5"
            >
                <div
                    :class="isLight ? 'border-slate-200' : 'border-slate-800'"
                    class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b pb-4"
                >
                    <div>
                        <h2
                            :class="isLight ? 'text-slate-900' : 'text-white'"
                            class="text-xs font-black uppercase tracking-wider"
                        >
                            Podsumowanie zamówienia
                        </h2>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Złożono: {{ formattedDate }}
                        </p>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 text-[11px]">
                        <span
                            :class="isLight ? 'bg-slate-100 text-slate-700' : 'bg-[#0B0F19] text-slate-300'"
                            class="px-3 py-1 rounded-full font-semibold inline-flex items-center gap-1.5"
                        >
                            <MapPin class="w-3.5 h-3.5 text-red-500" />
                            <span>{{ orderTypeLabel }}</span>
                        </span>

                        <span
                            :class="isPaid
                                ? 'bg-emerald-500/15 text-emerald-500'
                                : 'bg-amber-500/15 text-amber-500'"
                            class="px-3 py-1 rounded-full font-bold uppercase text-[10px]"
                        >
                            {{ isPaid ? 'Opłacone (PayU)' : (isOnlineOrder ? 'Oczekuje na PayU' : 'Płatność przy odbiorze') }}
                        </span>
                    </div>
                </div>

                <!-- DANE DOSTAWY / LOKALU -->
                <div
                    v-if="order.delivery_address || order.location?.name || order.notes"
                    :class="isLight ? 'bg-slate-50 border-slate-200' : 'bg-[#0B0F19] border-slate-800'"
                    class="rounded-2xl border p-4 space-y-1.5 text-xs"
                >
                    <div v-if="order.location?.name">
                        <span class="text-slate-500">Lokal realizujący: </span>
                        <strong :class="isLight ? 'text-slate-900' : 'text-white'">{{ order.location.name }}</strong>
                    </div>
                    <div v-if="order.delivery_address">
                        <span class="text-slate-500">Adres dostawy: </span>
                        <strong :class="isLight ? 'text-slate-900' : 'text-white'">{{ order.delivery_address }}</strong>
                    </div>
                    <div v-if="order.notes">
                        <span class="text-slate-500">Uwagi do zamówienia: </span>
                        <span class="italic">{{ order.notes }}</span>
                    </div>
                </div>

                <!-- LISTA ZAMÓWIONYCH DAŃ -->
                <div class="divide-y" :class="isLight ? 'divide-slate-100' : 'divide-slate-800/80'">
                    <div
                        v-for="item in order.items"
                        :key="item.id"
                        class="py-3 first:pt-0 last:pb-0 flex items-start justify-between gap-4 text-xs"
                    >
                        <div class="space-y-1">
                            <div class="font-bold" :class="isLight ? 'text-slate-900' : 'text-white'">
                                <span class="text-amber-500 font-mono mr-1.5">{{ item.quantity }}×</span>
                                <span>{{ item.variant?.product?.name || item.product_name || 'Pozycja z menu' }}</span>
                                <span
                                    v-if="item.variant?.size_name"
                                    class="text-[11px] font-normal text-slate-500 ml-1.5"
                                >
                                    ({{ item.variant.size_name }})
                                </span>
                            </div>

                            <!-- Wybrane opcje -->
                            <div
                                v-if="item.selected_options && item.selected_options.length > 0"
                                class="text-[11px] text-slate-500 pl-5"
                            >
                                {{ item.selected_options.map(o => o.name).join(', ') }}
                            </div>

                            <!-- Modyfikatory BOM (+ / -) -->
                            <div
                                v-if="item.modifiers && item.modifiers.length > 0"
                                class="text-[11px] pl-5 flex flex-wrap gap-1.5"
                            >
                                <span
                                    v-for="mod in item.modifiers"
                                    :key="mod.id"
                                    :class="mod.action === 'ADD' ? 'text-emerald-500' : 'text-red-400'"
                                >
                                    {{ mod.action === 'ADD' ? '+' : '-' }} {{ mod.ingredient?.name || 'Składnik' }}
                                </span>
                            </div>
                        </div>

                        <div
                            :class="isLight ? 'text-slate-900' : 'text-slate-200'"
                            class="font-mono font-bold shrink-0"
                        >
                            {{ formatPrice(getItemTotal(item)) }}
                        </div>
                    </div>
                </div>

                <!-- SUMA KOŃCOWA -->
                <div
                    :class="isLight ? 'border-slate-200' : 'border-slate-800'"
                    class="border-t pt-4 flex items-center justify-between"
                >
                    <span class="text-xs font-bold uppercase tracking-wider text-slate-500">
                        Łączna kwota zamówienia
                    </span>
                    <span class="text-xl font-black font-mono text-emerald-500">
                        {{ formatPrice(order.total_price) }}
                    </span>
                </div>
            </section>

            <!-- KONTAKT DO LOKALU -->
            <div
                v-if="restaurantPhone"
                class="text-center text-xs text-slate-500 pt-2"
            >
                Masz pytanie dotyczące swojego zamówienia? Zadzwoń do nas:
                <a
                    :href="`tel:${restaurantPhone}`"
                    class="text-amber-500 hover:text-amber-400 font-mono font-bold inline-flex items-center gap-1 ml-1"
                >
                    <Phone class="w-3.5 h-3.5" />
                    <span>{{ restaurantPhone }}</span>
                </a>
            </div>

        </main>
    </div>
</template>