<script setup>
import { onMounted, onUnmounted, computed, ref, watch } from 'vue';
import { Head, router } from '@inertiajs/vue3';
import QRCode from 'qrcode';
import DemoRoleSwitcher from '@/Components/DemoRoleSwitcher.vue';
import { 
    Navigation, Volume2, VolumeX, PackageCheck, 
    CheckCircle2, MapPin, Phone, Car, Utensils,
    Flame, Sparkles, Printer, ShoppingBag, QrCode, Share2, Smartphone, Banknote, UserPlus
} from 'lucide-vue-next';

const props = defineProps({
    orders: {
        type: Array,
        default: () => []
    },
    can_navigate: {
        type: Boolean,
        default: false
    },
    pizzeria_address: {
        type: String,
        default: ''
    },
    pizzeria_coords: {
        type: Object,
        default: () => ({ lat: 53.1301, lng: 23.1558 })
    },
    unsettled_cash: {
        type: Number,
        default: 0
    }
});

let pollInterval = null;
let map = null;
let markersGroup = null;
let installPromptEvent = null;
let lastRouteBoundsKey = '';

const isAudioEnabled = ref(false);
const previousOrdersCount = ref(props.orders?.length || 0);
const installPanelOpen = ref(false);
const canInstallApp = ref(false);
const installMessage = ref('');
const driverAppUrl = ref('');
const qrImageUrl = ref('');

const formattedUnsettledCash = computed(() => Number(props.unsettled_cash || 0).toFixed(2));

const getOrderStopNumber = (order, fallbackIdx) => (
    order?.route_stop || order?.route_sequence || (fallbackIdx + 1)
);

const getOrderPhone = (order) => (
    order?.phone || order?.customer_phone || ''
);

const getOrderDisplayNumber = (order) => (
    order?.order_number ? `${order.order_number} (#${order.id})` : `#${order.id}`
);

const handleBeforeInstallPrompt = (event) => {
    event.preventDefault();
    installPromptEvent = event;
    canInstallApp.value = true;
};

const installApp = async () => {
    if (!installPromptEvent) return;

    try {
        installPromptEvent.prompt();
        const choice = await installPromptEvent.userChoice;
        installMessage.value = choice.outcome === 'accepted'
            ? 'Aplikacja kuriera została dodana do urządzenia.'
            : 'Instalacja została anulowana. Możesz ją uruchomić później z menu przeglądarki.';
    } catch (error) {
        installMessage.value = error.message || 'Nie udało się uruchomić instalacji aplikacji.';
    } finally {
        installPromptEvent = null;
        canInstallApp.value = false;
    }
};

const shareDriverApp = async () => {
    try {
        if (navigator.share) {
            await navigator.share({
                title: 'Panel Kuriera Ingastro',
                text: 'Otwórz panel kuriera i zaloguj się na swoje konto.',
                url: driverAppUrl.value,
            });
            installMessage.value = 'Link do panelu został udostępniony.';
            return;
        }

        if (!navigator.clipboard?.writeText) {
            throw new Error('Ta przeglądarka nie obsługuje udostępniania ani kopiowania linku.');
        }

        await navigator.clipboard.writeText(driverAppUrl.value);
        installMessage.value = 'Link do panelu został skopiowany.';
    } catch (error) {
        if (error.name !== 'AbortError') {
            installMessage.value = error.message || 'Nie udało się udostępnić linku.';
        }
    }
};

const enableAudio = () => {
    isAudioEnabled.value = !isAudioEnabled.value;
    if (isAudioEnabled.value) {
        playChime();
    }
};

const playChime = () => {
    try {
        const AudioContext = window.AudioContext || window.webkitAudioContext;
        if (!AudioContext) return;
        const ctx = new AudioContext();

        const osc1 = ctx.createOscillator();
        const gain1 = ctx.createGain();
        osc1.type = 'sine';
        osc1.frequency.setValueAtTime(520, ctx.currentTime);
        gain1.gain.setValueAtTime(0.3, ctx.currentTime);
        gain1.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.4);
        osc1.connect(gain1);
        gain1.connect(ctx.destination);
        osc1.start(ctx.currentTime);
        osc1.stop(ctx.currentTime + 0.4);

        const osc2 = ctx.createOscillator();
        const gain2 = ctx.createGain();
        osc2.type = 'sine';
        osc2.frequency.setValueAtTime(650, ctx.currentTime + 0.15);
        gain2.gain.setValueAtTime(0.4, ctx.currentTime + 0.15);
        gain2.gain.exponentialRampToValueAtTime(0.001, ctx.currentTime + 0.7);
        osc2.connect(gain2);
        gain2.connect(ctx.destination);
        osc2.start(ctx.currentTime + 0.15);
        osc2.stop(ctx.currentTime + 0.7);
    } catch (e) {
        console.warn('Błąd odtwarzania dźwięku:', e);
    }
};

const googleMapsUrl = computed(() => {
    return getGoogleMapsUrl(props.orders || []);
});

const getGoogleMapsUrl = (orders) => {
    const validOrders = orders.filter(o => o.delivery_address || hasCoordinates(o));
    if (validOrders.length === 0) return '#';

    const startLat = props.pizzeria_coords?.lat ?? 53.1301;
    const startLng = props.pizzeria_coords?.lng ?? 23.1558;
    const origin = (props.pizzeria_address && props.pizzeria_address.trim() !== '')
        ? props.pizzeria_address.trim()
        : `${startLat},${startLng}`;

    const getPoint = (o) => (o.delivery_address && o.delivery_address.trim() !== '')
        ? o.delivery_address.trim()
        : `${o.lat},${o.lng}`;

    const lastOrder = validOrders[validOrders.length - 1];
    const destination = getPoint(lastOrder);

    const waypoints = validOrders
        .slice(0, validOrders.length - 1)
        .map(o => getPoint(o))
        .join('|');

    const params = new URLSearchParams({
        api: '1',
        origin,
        destination,
        travelmode: 'driving',
    });
    if (waypoints) params.set('waypoints', waypoints);
    return `https://www.google.com/maps/dir/?${params.toString()}`;
};

const googleMapsUrlForGroup = (routeGroup) => getGoogleMapsUrl(
    (props.orders || []).filter(order => order.route_group === routeGroup)
);

const hasCoordinates = (order) => (
    order?.lat !== null
    && order?.lat !== undefined
    && order?.lng !== null
    && order?.lng !== undefined
    && Number.isFinite(Number(order.lat))
    && Number.isFinite(Number(order.lng))
);

const getStatusBadge = (status) => {
    switch (status) {
        case 'w_dostawie':
            return { 
                label: 'W trasie', 
                bg: 'bg-emerald-50 dark:bg-emerald-950 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-800', 
                icon: Car 
            };
        case 'gotowe':
            return { 
                label: 'Gotowe do odbioru', 
                bg: 'bg-amber-50 dark:bg-amber-950 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-800', 
                icon: CheckCircle2 
            };
        case 'w_przygotowaniu':
            return { 
                label: 'W piecu', 
                bg: 'bg-orange-50 dark:bg-orange-950 text-orange-700 dark:text-orange-400 border-orange-200 dark:border-orange-800', 
                icon: Flame 
            };
        default:
            return { 
                label: 'Nowe', 
                bg: 'bg-blue-50 dark:bg-blue-950 text-blue-700 dark:text-blue-400 border-blue-200 dark:border-blue-800', 
                icon: Sparkles 
            };
    }
};

onMounted(() => {
    driverAppUrl.value = route('driver.dashboard');
    QRCode.toDataURL(driverAppUrl.value, { width: 320, margin: 2 })
        .then((dataUrl) => { qrImageUrl.value = dataUrl; })
        .catch((error) => { installMessage.value = error.message || 'Nie udało się wygenerować kodu QR.'; });
    window.addEventListener('beforeinstallprompt', handleBeforeInstallPrompt);

    pollInterval = setInterval(() => {
        router.reload({ 
            only: ['orders', 'pizzeria_address', 'pizzeria_coords', 'unsettled_cash'], 
            preserveScroll: true, 
            preserveState: true 
        });
    }, 5000);

    if (window.L) {
        initMap();
    } else {
        const link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.css';
        document.head.appendChild(link);

        const script = document.createElement('script');
        script.src = 'https://unpkg.com/leaflet@1.9.4/dist/leaflet.js';
        script.onload = () => initMap();
        document.head.appendChild(script);
    }
});

onUnmounted(() => {
    if (pollInterval) clearInterval(pollInterval);
    window.removeEventListener('beforeinstallprompt', handleBeforeInstallPrompt);
});

const escapeHtml = (value) => String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');

const renderMarkers = () => {
    if (!map || !markersGroup || !window.L) return;

    markersGroup.clearLayers();

    const startLat = Number(props.pizzeria_coords?.lat ?? 53.1301);
    const startLng = Number(props.pizzeria_coords?.lng ?? 23.1558);

    const restaurantIcon = L.divIcon({
        className: 'custom-restaurant-icon',
        html: `<div style="background-color:#0f172a;color:#fbbf24;font-weight:900;font-size:10px;border-radius:9999px;width:34px;height:34px;display:flex;align-items:center;justify-content:center;border:2px solid #f59e0b;box-shadow:0 4px 8px rgba(0,0,0,0.4);">START</div>`,
        iconSize: [34, 34],
        iconAnchor: [17, 17],
        popupAnchor: [0, -17],
    });

    L.marker([startLat, startLng], { icon: restaurantIcon })
        .addTo(markersGroup)
        .bindPopup(`
            <div style="font-family:sans-serif;min-width:180px;">
                <strong style="color:#b45309;">🏠 Lokal (Start trasy)</strong><br>
                <span style="font-size:12px;color:#1e293b;">${escapeHtml(props.pizzeria_address || 'Adres lokalu')}</span>
            </div>
        `);

    const safeOrders = props.orders || [];
    const routes = new Map();
    safeOrders.forEach((order) => {
        if (!hasCoordinates(order)) return;
        const group = order.route_group || 'route';
        if (!routes.has(group)) routes.set(group, []);
        routes.get(group).push([Number(order.lat), Number(order.lng)]);
    });

    const bounds = [[startLat, startLng]];
    const routeColors = ['#0f766e', '#7c3aed', '#2563eb', '#db2777', '#65a30d'];
    let routeIndex = 0;
    routes.forEach((stops) => {
        if (stops.length === 0) return;
        const routePoints = [[startLat, startLng], ...stops];
        L.polyline(routePoints, {
            color: routeColors[routeIndex % routeColors.length],
            weight: 4,
            opacity: 0.75,
            dashArray: '8, 8',
        }).addTo(markersGroup);
        bounds.push(...stops);
        routeIndex++;
    });

    if (bounds.length > 1) {
        const boundsKey = JSON.stringify(bounds);
        if (boundsKey !== lastRouteBoundsKey) {
            map.fitBounds(bounds, { padding: [32, 32], maxZoom: 14 });
            lastRouteBoundsKey = boundsKey;
        }
    } else {
        map.setView([startLat, startLng], 13);
    }

    safeOrders.forEach((order, index) => {
        if (hasCoordinates(order)) {
            const seq = getOrderStopNumber(order, index);
            const isUnassigned = order.route_group === 'unassigned';
            const badgeText = isUnassigned ? `?${seq}` : `${seq}`;
            const isPickedUp = order.status === 'w_dostawie';
            const color = isPickedUp ? '#10b981' : '#f59e0b';
            const statusText = isPickedUp ? 'Odebrane z kuchni' : 'Oczekuje na odbiór';
            const statusStyle = isPickedUp
                ? 'background:#dcfce7;color:#166534;'
                : 'background:#fef3c7;color:#92400e;';

            const phone = getOrderPhone(order);
            const phoneLine = phone
                ? `<div style="margin-top:6px;"><a href="tel:${escapeHtml(phone.replace(/\s+/g, ''))}" style="color:#2563eb;font-weight:700;text-decoration:none;font-size:13px;">📞 ${escapeHtml(phone)}</a></div>`
                : `<div style="margin-top:4px;color:#64748b;font-size:11px;">Brak numeru telefonu</div>`;

            const customIcon = L.divIcon({
                className: 'custom-div-icon',
                html: `<div style="background-color: ${color}; color: white; font-weight: 900; font-size: 12px; border-radius: 50%; width: 32px; height: 32px; display: flex; align-items: center; justify-content: center; border: 2.5px ${isUnassigned ? 'dashed' : 'solid'} white; box-shadow: 0 4px 8px rgba(0,0,0,0.35); cursor: pointer;">${badgeText}</div>`,
                iconSize: [32, 32],
                iconAnchor: [16, 16],
                popupAnchor: [0, -16],
            });

            L.marker([Number(order.lat), Number(order.lng)], { icon: customIcon })
                .addTo(markersGroup)
                .bindPopup(`
                    <div style="font-family:sans-serif;min-width:215px;line-height:1.4;">
                        <div style="display:flex;justify-content:space-between;align-items:center;gap:6px;margin-bottom:4px;">
                            <strong style="font-size:13px;color:#0f172a;">#${badgeText} • Numer zamówienia ${escapeHtml(getOrderDisplayNumber(order))}</strong>
                            <span style="${statusStyle}padding:2px 6px;border-radius:6px;font-size:10px;font-weight:700;">${statusText}</span>
                        </div>
                        <div style="font-size:11px;color:#64748b;margin-bottom:4px;">
                            🚚 <strong>Trasa:</strong> ${escapeHtml(order.route_group_label || 'Moja trasa')}
                        </div>
                        <div style="font-size:12px;color:#334155;">
                            📍 <strong>Adres:</strong> ${escapeHtml(order.delivery_address)}
                        </div>
                        ${phoneLine}
                    </div>
                `);
        }
    });
};

const initMap = () => {
    const mapContainer = document.getElementById('driver-map');
    if (!mapContainer || map) return;

    map = L.map('driver-map').setView([props.pizzeria_coords.lat, props.pizzeria_coords.lng], 13);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        maxZoom: 19,
    }).addTo(map);

    markersGroup = L.layerGroup().addTo(map);
    renderMarkers();
};

watch(() => [props.orders, props.pizzeria_coords, props.pizzeria_address], ([newOrders]) => {
    renderMarkers();

    const newCount = newOrders?.length || 0;
    if (newCount > previousOrdersCount.value && isAudioEnabled.value) {
        playChime();
    }
    previousOrdersCount.value = newCount;
}, { deep: true });

const takeOrder = (orderId) => {
    router.post(route('driver.take', orderId));
};

const pickupOrder = (orderId) => {
    router.post(route('driver.pickup', orderId));
};

const completeOrder = (orderId) => {
    if (confirm('Czy zamówienie zostało doręczone do klienta?')) {
        router.post(route('driver.complete', orderId));
    }
};
</script>

<template>
    <Head title="Panel Kuriera">
        <link rel="manifest" href="/manifest.json" />
    </Head>

    <div class="min-h-screen bg-slate-100 dark:bg-slate-950 text-slate-900 dark:text-white p-4 pb-24 font-sans space-y-4 transition-colors duration-200">
        
        <!-- NAGŁÓWEK KIEROWCY -->
        <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 space-y-3 shadow-md dark:shadow-xl transition-colors">
            <div class="flex flex-col sm:flex-row sm:justify-between sm:items-center gap-3">
                <div class="flex items-center space-x-2.5">
                    <div class="p-2 bg-amber-500/10 border border-amber-500/20 text-amber-600 dark:text-amber-500 rounded-xl shrink-0">
                        <Car class="w-5 h-5" />
                    </div>
                    <div>
                        <h1 class="text-base font-black text-amber-600 dark:text-amber-400 uppercase tracking-wider">
                            Panel Kuriera
                        </h1>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                            Aktywne pozycje na trasie: <strong class="text-slate-900 dark:text-white font-mono">{{ orders?.length || 0 }}</strong>
                            <span v-if="pizzeria_address" class="block sm:inline sm:ml-2 text-slate-400">• Start: {{ pizzeria_address }}</span>
                        </p>
                    </div>
                </div>
                
                <div class="flex flex-wrap items-center gap-2">
                    <!-- LICZNIK GOTÓWKI DO ROZLICZENIA (KASETKA KIEROWCY) -->
                    <div
                        v-if="can_navigate"
                        class="px-3 py-2 rounded-xl text-xs border border-emerald-200 dark:border-emerald-800/80 bg-emerald-50 dark:bg-emerald-950/70 text-emerald-800 dark:text-emerald-300 flex items-center space-x-1.5 shadow-sm"
                        title="Suma gotówki pobranej od klientów w bieżącej zmianie (do rozliczenia z managerem)"
                    >
                        <Banknote class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" />
                        <span class="font-semibold">Kasetka:</span>
                        <span class="font-mono font-black">{{ formattedUnsettledCash }} zł</span>
                    </div>

                    <button
                        type="button"
                        @click="installPanelOpen = !installPanelOpen"
                        class="px-3 py-2 rounded-xl text-xs border border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-950/50 text-sky-700 dark:text-sky-300 flex items-center space-x-1.5 transition cursor-pointer"
                    >
                        <QrCode class="w-4 h-4" />
                        <span>QR / Aplikacja</span>
                    </button>
                    <button
                        v-if="canInstallApp"
                        type="button"
                        @click="installApp"
                        class="px-3 py-2 rounded-xl text-xs border border-emerald-600 bg-emerald-600 hover:bg-emerald-500 text-white flex items-center space-x-1.5 transition cursor-pointer"
                    >
                        <Smartphone class="w-4 h-4" />
                        <span>Zainstaluj</span>
                    </button>
                    <button
                        type="button"
                        @click="enableAudio"
                        :class="isAudioEnabled
                            ? 'bg-emerald-50 dark:bg-emerald-950/80 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-800'
                            : 'bg-amber-600 text-white border-amber-600 font-black animate-pulse'"
                        class="px-3 py-2 rounded-xl text-xs border flex items-center space-x-1.5 transition shadow cursor-pointer"
                    >
                        <Volume2 v-if="isAudioEnabled" class="w-4 h-4" />
                        <VolumeX v-else class="w-4 h-4" />
                        <span>{{ isAudioEnabled ? 'Dźwięk WŁ' : 'Włącz dźwięk' }}</span>
                    </button>
                </div>
            </div>

            <div
                v-if="installPanelOpen"
                class="bg-slate-50 dark:bg-slate-950/70 border border-slate-200 dark:border-slate-800 rounded-2xl p-4 grid grid-cols-1 sm:grid-cols-[auto_1fr] gap-4 items-center"
            >
                <div class="bg-white p-2 rounded-xl w-fit mx-auto sm:mx-0">
                    <img :src="qrImageUrl" alt="Kod QR do panelu kuriera Ingastro" class="w-36 h-36 object-contain" />
                </div>
                <div class="space-y-2 text-xs">
                    <h2 class="font-black uppercase tracking-wide text-slate-900 dark:text-white">Aplikacja dla kuriera</h2>
                    <p class="text-slate-600 dark:text-slate-400 leading-relaxed">
                        Zeskanuj kod telefonem albo udostępnij link. Panel wymaga zalogowania na indywidualne konto kuriera.
                        Po otwarciu linku wybierz w menu przeglądarki „Zainstaluj aplikację” lub „Dodaj do ekranu głównego”.
                    </p>
                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            @click="shareDriverApp"
                            class="px-3 py-2 rounded-lg bg-slate-200 dark:bg-slate-800 hover:bg-slate-300 dark:hover:bg-slate-700 font-bold inline-flex items-center gap-1.5 cursor-pointer"
                        >
                            <Share2 class="w-3.5 h-3.5" />
                            <span>Udostępnij link</span>
                        </button>
                        <button
                            v-if="canInstallApp"
                            type="button"
                            @click="installApp"
                            class="px-3 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold inline-flex items-center gap-1.5 cursor-pointer"
                        >
                            <Smartphone class="w-3.5 h-3.5" />
                            <span>Zainstaluj tutaj</span>
                        </button>
                    </div>
                    <p v-if="installMessage" role="status" class="text-emerald-600 dark:text-emerald-400 font-semibold">
                        {{ installMessage }}
                    </p>
                </div>
            </div>

            <a
                v-if="can_navigate"
                :href="googleMapsUrl" 
                target="_blank"
                rel="noopener noreferrer"
                :class="(orders?.length || 0) === 0 ? 'pointer-events-none opacity-50' : ''"
                class="w-full bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white px-4 py-3 rounded-xl text-xs font-black uppercase tracking-wider flex items-center justify-center space-x-2 shadow-lg transition"
            >
                <Navigation class="w-4 h-4" />
                <span>Nawiguj całą trasę w Google Maps</span>
            </a>
        </div>

        <!-- MAPA I LEGENDA -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden shadow-md transition-colors">
            <div class="h-64 sm:h-72 w-full relative z-10">
                <div id="driver-map" class="h-full w-full"></div>
            </div>
            <div class="px-4 py-2.5 bg-slate-50 dark:bg-slate-950/70 border-t border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-between gap-2 text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                <div class="flex flex-wrap items-center gap-4">
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-3.5 h-3.5 rounded-full bg-emerald-500 border border-white shadow-sm inline-block"></span>
                        Odebrane z kuchni (w trasie)
                    </span>
                    <span class="inline-flex items-center gap-1.5">
                        <span class="w-3.5 h-3.5 rounded-full bg-amber-500 border border-white shadow-sm inline-block"></span>
                        Oczekuje na odebranie z kuchni
                    </span>
                </div>
                <span class="text-[10px] text-slate-400">Kliknij numer na mapie, aby zobaczyć adres i telefon</span>
            </div>
        </div>

        <!-- LISTA PUNKTÓW -->
        <div class="space-y-3">
            <h2 class="text-xs font-black text-slate-500 dark:text-slate-400 uppercase tracking-wider pl-1">Lista Zamówień (Optymalna Kolejność):</h2>

            <template v-for="(order, idx) in (orders || [])" :key="order.id">
                <div
                    v-if="idx === 0 || order.route_group !== orders[idx - 1].route_group"
                    class="flex items-center justify-between gap-3 px-1 pt-2"
                >
                    <h3 class="text-xs font-black text-slate-700 dark:text-slate-200 uppercase tracking-wider">
                        {{ order.route_group_label || 'Trasa dostaw' }}
                    </h3>
                    <a
                        v-if="!can_navigate"
                        :href="googleMapsUrlForGroup(order.route_group)"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="text-[10px] font-bold text-emerald-700 dark:text-emerald-400 underline"
                    >
                        Nawiguj tę trasę
                    </a>
                </div>

                <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-4 space-y-3 shadow-md transition-colors">
                    <div class="flex items-start justify-between gap-2">
                        <div class="flex items-start space-x-3 w-full">
                            <div :class="order.status === 'w_dostawie' ? 'bg-emerald-600' : 'bg-amber-500'" class="h-8 w-8 rounded-full text-white font-black text-xs flex items-center justify-center shrink-0 mt-0.5 shadow">
                                {{ order.route_group === 'unassigned' ? `?${getOrderStopNumber(order, idx)}` : getOrderStopNumber(order, idx) }}
                            </div>

                            <div class="space-y-1.5 flex-1 min-w-0">
                                <div class="flex items-center space-x-2 flex-wrap gap-1">
                                    <h3 class="font-bold text-xs uppercase text-slate-900 dark:text-white flex items-center space-x-1">
                                        <MapPin class="w-3.5 h-3.5 text-amber-500 shrink-0" />
                                        <span>{{ order.delivery_address }}</span>
                                    </h3>
                                    
                                    <span :class="getStatusBadge(order.status).bg" class="text-[9px] font-black uppercase px-2 py-0.5 rounded border flex items-center space-x-1">
                                        <component :is="getStatusBadge(order.status).icon" class="w-3 h-3" />
                                        <span>{{ getStatusBadge(order.status).label }}</span>
                                    </span>
                                </div>

                                <p class="text-[11px] text-slate-600 dark:text-slate-400 font-medium">
                                    Zamówienie {{ getOrderDisplayNumber(order) }} — <span class="text-emerald-600 dark:text-emerald-400 font-mono font-bold">{{ order.total_price }} zł</span>
                                    <span :class="order.payment_status === 'opłacone' ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400 font-bold'">
                                        ({{ order.payment_method }}{{ order.payment_status === 'opłacone' ? ' - OPŁACONE' : ' - DO POBRANIA' }})
                                    </span>
                                </p>

                                <p v-if="getOrderPhone(order)" class="text-[11px] text-amber-600 dark:text-amber-400 font-mono font-bold flex items-center space-x-1">
                                    <Phone class="w-3 h-3 text-amber-500" />
                                    <a :href="'tel:' + getOrderPhone(order).replace(/\s+/g, '')" class="underline hover:text-amber-700 dark:hover:text-amber-300">{{ getOrderPhone(order) }}</a>
                                </p>

                                <div v-if="order.notes || order.nip" class="space-y-1 pt-0.5">
                                    <div
                                        v-if="order.notes"
                                        class="bg-amber-500/15 border border-amber-500/40 text-amber-800 dark:text-amber-300 rounded-xl px-2.5 py-1.5 text-[11px] font-semibold leading-snug"
                                    >
                                        📝 {{ order.notes }}
                                    </div>
                                    <div
                                        v-if="order.nip"
                                        class="bg-sky-500/15 border border-sky-500/40 text-sky-800 dark:text-sky-300 rounded-xl px-2.5 py-1 text-[10px] font-mono font-bold"
                                    >
                                        🧾 FAKTURA VAT — NIP: {{ order.nip }}
                                    </div>
                                </div>

                                <div
                                    v-if="order.items && order.items.length > 0"
                                    class="bg-slate-50 dark:bg-slate-950/70 border border-slate-200/80 dark:border-slate-800 rounded-xl p-2.5 space-y-1.5 mt-1"
                                >
                                    <div class="text-[10px] font-black uppercase tracking-wider text-slate-400 flex items-center space-x-1">
                                        <ShoppingBag class="w-3 h-3" />
                                        <span>Zawartość paczki ({{ order.items.length }}):</span>
                                    </div>

                                    <div v-for="item in order.items" :key="item.id" class="text-[11px] leading-snug">
                                        <div class="font-bold text-slate-800 dark:text-slate-200">
                                            <span class="text-amber-600 dark:text-amber-400 font-mono">{{ item.quantity }}×</span>
                                            {{ item.variant?.product?.name || 'Pozycja' }}
                                            <span v-if="item.variant?.size_name" class="text-slate-400 font-normal">({{ item.variant.size_name }})</span>
                                        </div>

                                        <div
                                            v-if="item.selected_options && item.selected_options.length > 0"
                                            class="pl-3 text-[10px] font-semibold text-amber-700 dark:text-amber-400"
                                        >
                                            • {{ item.selected_options.map(o => o.name).join(', ') }}
                                        </div>

                                        <div
                                            v-if="item.modifiers && item.modifiers.length > 0"
                                            class="pl-3 text-[10px] font-semibold text-slate-500 dark:text-slate-400"
                                        >
                                            <span
                                                v-for="(mod, mIdx) in item.modifiers"
                                                :key="mod.id"
                                                :class="mod.action === 'ADD' ? 'text-emerald-600 dark:text-emerald-400' : 'text-red-500'"
                                            >
                                                {{ mod.action === 'ADD' ? '+' : '-' }}{{ mod.ingredient?.name }}<span v-if="mIdx < item.modifiers.length - 1">, </span>
                                            </span>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="pt-2 border-t border-slate-100 dark:border-slate-800 flex items-center gap-2">
                        <button
                            v-if="can_navigate && !order.driver_id"
                            @click="takeOrder(order.id)"
                            class="px-3.5 py-2.5 bg-sky-600 hover:bg-sky-500 text-white rounded-xl text-xs font-black uppercase transition shadow flex items-center justify-center space-x-1.5 cursor-pointer"
                        >
                            <UserPlus class="w-4 h-4" />
                            <span>Przejmij</span>
                        </button>

                        <button 
                            v-if="order.status !== 'w_dostawie'"
                            @click="pickupOrder(order.id)" 
                            class="flex-1 bg-amber-600 hover:bg-amber-500 text-white py-2.5 rounded-xl text-xs font-black uppercase transition shadow flex items-center justify-center space-x-1.5 cursor-pointer"
                        >
                            <PackageCheck class="w-4 h-4" />
                            <span>Odebrałem z kuchni</span>
                        </button>

                        <button 
                            v-else
                            @click="completeOrder(order.id)" 
                            class="flex-1 bg-emerald-600 hover:bg-emerald-500 text-white py-2.5 rounded-xl text-xs font-black uppercase transition shadow flex items-center justify-center space-x-1.5 cursor-pointer"
                        >
                            <CheckCircle2 class="w-4 h-4" />
                            <span>Dostarczono do klienta</span>
                        </button>

                        <a
                            :href="route('order.printReceipt', order.id)"
                            target="_blank"
                            class="px-3.5 py-2.5 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-xl transition flex items-center justify-center shrink-0"
                            title="Drukuj duplikat bonu (80mm)"
                        >
                            <Printer class="w-4 h-4" />
                        </a>
                    </div>
                </div>
            </template>

            <div v-if="(orders?.length || 0) === 0" class="text-center py-12 text-slate-500 dark:text-slate-400 italic text-xs bg-white dark:bg-slate-900/50 rounded-2xl border border-slate-200 dark:border-slate-800 flex flex-col items-center justify-center space-y-2 shadow-sm transition-colors">
                <Utensils class="w-8 h-8 text-slate-400 dark:text-slate-600" />
                <span>Brak aktywnych dostaw. Odpocznij chwilę w pizzerii!</span>
            </div>
        </div>

        <DemoRoleSwitcher />
    </div>
</template>