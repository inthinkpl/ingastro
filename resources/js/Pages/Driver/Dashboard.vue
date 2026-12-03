<script setup>
import { onMounted, onUnmounted, computed, ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import { 
    Navigation, Volume2, VolumeX, PackageCheck, 
    CheckCircle2, MapPin, Phone, Car, Utensils,
    Flame, Sparkles, Printer, ShoppingBag
} from 'lucide-vue-next';

const props = defineProps({
    orders: {
        type: Array,
        default: () => []
    },
    pizzeria_coords: {
        type: Object,
        default: () => ({ lat: 53.1325, lng: 23.1533 })
    }
});

let pollInterval = null;
let map = null;
let markersGroup = null;

const isAudioEnabled = ref(false);
const previousOrdersCount = ref(props.orders?.length || 0);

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
    const safeOrders = props.orders || [];
    const validOrders = safeOrders.filter(o => (o.lat && o.lng) || o.delivery_address);
    if (validOrders.length === 0) return '#';

    const startLat = props.pizzeria_coords?.lat || 53.1325;
    const startLng = props.pizzeria_coords?.lng || 23.1533;
    const origin = `${startLat},${startLng}`;
    
    const getPoint = (o) => (o.lat && o.lng) ? `${o.lat},${o.lng}` : encodeURIComponent(o.delivery_address);

    const lastOrder = validOrders[validOrders.length - 1];
    const destination = getPoint(lastOrder);

    const waypoints = validOrders
        .slice(0, validOrders.length - 1)
        .map(o => getPoint(o))
        .join('|');

    let url = `https://www.google.com/maps/dir/?api=1&origin=${origin}&destination=${destination}`;
    if (waypoints) url += `&waypoints=${waypoints}`;
    return url;
});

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
    pollInterval = setInterval(() => {
        router.reload({ 
            only: ['orders'], 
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
});

const renderMarkers = () => {
    if (!map || !markersGroup || !window.L) return;

    markersGroup.clearLayers();

    L.marker([props.pizzeria_coords.lat, props.pizzeria_coords.lng])
        .addTo(markersGroup)
        .bindPopup('<b>Pizzeria (Start)</b>');

    const safeOrders = props.orders || [];
    safeOrders.forEach((order, index) => {
        if (order && order.lat && order.lng) {
            const seq = order.route_sequence || (index + 1);
            const color = order.status === 'w_dostawie' ? '#10b981' : '#f59e0b';
            
            const customIcon = L.divIcon({
                className: 'custom-div-icon',
                html: `<div style="background-color: ${color}; color: white; font-weight: 900; border-radius: 50%; width: 28px; height: 28px; display: flex; align-items: center; justify-content: center; border: 2px solid white; box-shadow: 0 4px 6px rgba(0,0,0,0.3);">${seq}</div>`,
                iconSize: [28, 28],
                iconAnchor: [14, 14]
            });

            L.marker([order.lat, order.lng], { icon: customIcon })
                .addTo(markersGroup)
                .bindPopup(`<b>Dostawa #${seq}</b><br>${order.delivery_address}<br>Zamówienie #${order.id}`);
        }
    });
};

const initMap = () => {
    const mapContainer = document.getElementById('driver-map');
    if (!mapContainer || map) return;

    map = L.map('driver-map').setView([props.pizzeria_coords.lat, props.pizzeria_coords.lng], 13);

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        attribution: '&copy; OpenStreetMap contributors'
    }).addTo(map);

    markersGroup = L.layerGroup().addTo(map);
    renderMarkers();
};

watch(() => props.orders, (newOrders) => {
    renderMarkers();

    const newCount = newOrders?.length || 0;
    if (newCount > previousOrdersCount.value && isAudioEnabled.value) {
        playChime();
    }
    previousOrdersCount.value = newCount;
}, { deep: true });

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
    <div class="min-h-screen bg-slate-100 dark:bg-slate-950 text-slate-900 dark:text-white p-4 font-sans space-y-4 transition-colors duration-200">
        
        <!-- NAGŁÓWEK KIEROWCY -->
        <div class="bg-white dark:bg-slate-900 p-4 rounded-2xl border border-slate-200 dark:border-slate-800 space-y-3 shadow-md dark:shadow-xl transition-colors">
            <div class="flex justify-between items-center">
                <div class="flex items-center space-x-2.5">
                    <div class="p-2 bg-amber-500/10 border border-amber-500/20 text-amber-600 dark:text-amber-500 rounded-xl shrink-0">
                        <Car class="w-5 h-5" />
                    </div>
                    <div>
                        <h1 class="text-base font-black text-amber-600 dark:text-amber-400 uppercase tracking-wider">
                            Panel Kuriera
                        </h1>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Aktywne pozycje na trasie: <strong class="text-slate-900 dark:text-white font-mono">{{ orders?.length || 0 }}</strong></p>
                    </div>
                </div>
                
                <button 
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

            <a 
                :href="googleMapsUrl" 
                target="_blank"
                :class="(orders?.length || 0) === 0 ? 'pointer-events-none opacity-50' : ''"
                class="w-full bg-gradient-to-r from-emerald-600 to-teal-600 hover:from-emerald-500 hover:to-teal-500 text-white px-4 py-3 rounded-xl text-xs font-black uppercase tracking-wider flex items-center justify-center space-x-2 shadow-lg transition"
            >
                <Navigation class="w-4 h-4" />
                <span>Uruchom Nawigację (Google Maps)</span>
            </a>
        </div>

        <!-- MAPA -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl overflow-hidden h-56 w-full relative z-10 shadow-md transition-colors">
            <div id="driver-map" class="h-full w-full"></div>
        </div>

        <!-- LISTA PUNKTÓW -->
        <div class="space-y-3">
            <h2 class="text-xs font-black text-slate-500 dark:text-slate-400 uppercase tracking-wider pl-1">Lista Zamówień:</h2>

            <div v-for="(order, idx) in (orders || [])" :key="order.id" class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-4 space-y-3 shadow-md transition-colors">
                <div class="flex items-start justify-between gap-2">
                    <div class="flex items-start space-x-3 w-full">
                        <div :class="order.status === 'w_dostawie' ? 'bg-emerald-600' : 'bg-amber-500'" class="h-8 w-8 rounded-full text-white font-black text-xs flex items-center justify-center shrink-0 mt-0.5 shadow">
                            {{ order.route_sequence || (idx + 1) }}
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
                                Zamówienie #{{ order.id }} — <span class="text-emerald-600 dark:text-emerald-400 font-mono font-bold">{{ order.total_price }} zł</span>
                                <span :class="order.payment_status === 'opłacone' ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400 font-bold'">
                                    ({{ order.payment_method }}{{ order.payment_status === 'opłacone' ? ' - OPŁACONE' : ' - DO POBRANIA' }})
                                </span>
                            </p>

                            <p v-if="order.phone" class="text-[11px] text-amber-600 dark:text-amber-400 font-mono font-bold flex items-center space-x-1">
                                <Phone class="w-3 h-3 text-amber-500" />
                                <a :href="'tel:' + order.phone" class="underline hover:text-amber-700 dark:hover:text-amber-300">{{ order.phone }}</a>
                            </p>

                            <!-- UWAGI DO DOSTAWY (DOMOFON / KLATKA) ORAZ FAKTURA VAT -->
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

                            <!-- ZAWARTOŚĆ ZAMÓWIENIA (DO WERYFIKACJI SOSÓW / NAPOJÓW PRZY WYDANIU) -->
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

                                    <!-- Wybrane opcje (np. sosy, napoje) -->
                                    <div
                                        v-if="item.selected_options && item.selected_options.length > 0"
                                        class="pl-3 text-[10px] font-semibold text-amber-700 dark:text-amber-400"
                                    >
                                        • {{ item.selected_options.map(o => o.name).join(', ') }}
                                    </div>

                                    <!-- Dodatki EXTRA / BEZ -->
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

            <div v-if="(orders?.length || 0) === 0" class="text-center py-12 text-slate-500 dark:text-slate-400 italic text-xs bg-white dark:bg-slate-900/50 rounded-2xl border border-slate-200 dark:border-slate-800 flex flex-col items-center justify-center space-y-2 shadow-sm transition-colors">
                <Utensils class="w-8 h-8 text-slate-400 dark:text-slate-600" />
                <span>Brak aktywnych dostaw. Odpocznij chwilę w pizzerii!</span>
            </div>
        </div>

    </div>
</template>