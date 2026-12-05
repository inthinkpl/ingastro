<script setup>
import { computed, onMounted } from 'vue';
import { Head } from '@inertiajs/vue3';
import { Printer, X } from 'lucide-vue-next';

const props = defineProps({
    order: { type: Object, required: true },
    restaurantName: { type: String, default: 'Ingastro Lokal' },
    restaurantAddress: { type: String, default: '' },
    restaurantPhone: { type: String, default: '' },
    restaurantNip: { type: String, default: '' }
});

const triggerPrint = () => {
    window.print();
};

const closeWindow = () => {
    window.close();
};

onMounted(() => {
    setTimeout(() => {
        window.print();
    }, 300);
});

const orderTypeLabel = computed(() => {
    const map = {
        lokal: props.order.table_number ? `STOLIK #${props.order.table_number}` : 'NA MIEJSCU (LOKAL)',
        wynos: 'ODBIÓR WŁASNY (WYNOS)',
        dostawa: 'DOSTAWA POD ADRES'
    };
    return map[props.order.type] || String(props.order.type || '').toUpperCase();
});

const paymentMethodLabel = computed(() => {
    const map = {
        gotówka: 'Gotówka',
        karta: 'Karta płatnicza',
        blik: 'BLIK (Online)',
        payu: 'PayU (Online)',
        online: 'Płatność Online'
    };
    return map[props.order.payment_method] || props.order.payment_method || 'Nie określono';
});

const isPaid = computed(() => props.order.payment_status === 'opłacone');

const formatDate = (dateStr) => {
    if (!dateStr) return '';
    const d = new Date(dateStr);
    return d.toLocaleString('pl-PL', {
        day: '2-digit',
        month: '2-digit',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit'
    });
};

const getItemLineTotal = (item) => {
    if (item.subtotal !== undefined && item.subtotal !== null) {
        return Number(item.subtotal).toFixed(2);
    }
    const unit = Number(item.unit_price ?? item.price ?? item.variant?.price ?? 0);
    return (unit * Number(item.quantity || 1)).toFixed(2);
};

const orderTotal = computed(() => {
    return Number(props.order.total_price ?? props.order.total ?? 0).toFixed(2);
});

const deliveryCost = computed(() => {
    return Number(props.order.delivery_cost ?? 0);
});

const packagingCost = computed(() => {
    return Number(props.order.packaging_cost ?? 0);
});

const discountAmount = computed(() => {
    return Number(props.order.discount_amount ?? 0) + Number(props.order.loyalty_discount ?? 0);
});
</script>

<template>
    <Head :title="`Bon #${order.order_number || order.id}`" />

    <div class="min-h-screen bg-slate-200 py-6 px-3 flex flex-col items-center print:bg-white print:p-0 print:min-h-0">
        
        <!-- PASEK AKCJI (WIDOCZNY TYLKO NA EKRANIE) -->
        <div class="w-full max-w-[80mm] mb-4 flex items-center justify-between gap-2 print:hidden">
            <button
                type="button"
                @click="triggerPrint"
                class="flex-1 bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs uppercase py-2.5 px-4 rounded-xl flex items-center justify-center space-x-2 shadow cursor-pointer"
            >
                <Printer class="w-4 h-4" />
                <span>Drukuj bon</span>
            </button>

            <button
                type="button"
                @click="closeWindow"
                class="bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 font-bold text-xs uppercase py-2.5 px-3 rounded-xl flex items-center justify-center cursor-pointer"
                title="Zamknij okno"
            >
                <X class="w-4 h-4" />
            </button>
        </div>

        <!-- WYDRUK TERMICZNY 80MM -->
        <div class="receipt-paper w-[80mm] bg-white text-black font-mono text-[12px] leading-snug p-4 shadow-xl print:shadow-none print:w-full print:p-1.5">
            
            <!-- NAGŁÓWEK LOKALU -->
            <div class="text-center border-b-2 border-dashed border-black pb-2.5 mb-2.5">
                <div class="text-base font-black uppercase tracking-wide">
                    {{ order.location?.name || restaurantName }}
                </div>
                <div v-if="order.location?.address || restaurantAddress" class="text-[11px] mt-0.5">
                    {{ order.location?.address || restaurantAddress }}
                </div>
                <div v-if="order.location?.phone || restaurantPhone" class="text-[11px]">
                    Tel: {{ order.location?.phone || restaurantPhone }}
                </div>
                <div v-if="restaurantNip" class="text-[11px]">
                    NIP: {{ restaurantNip }}
                </div>
            </div>

            <!-- NUMER ZAMÓWIENIA I TYP REALIZACJI -->
            <div class="text-center border-b-2 border-dashed border-black pb-2.5 mb-2.5">
                <div class="text-[11px] uppercase">Bon zamówienia</div>
                <div class="text-2xl font-black tracking-tight my-0.5">
                    #{{ order.order_number || order.id }}
                </div>
                <div class="inline-block border-2 border-black px-2.5 py-0.5 font-black text-sm uppercase mt-1">
                    {{ orderTypeLabel }}
                </div>
                <div class="text-[11px] mt-1.5">
                    {{ formatDate(order.created_at) }}
                </div>
                <div v-if="order.source" class="text-[10px] uppercase mt-0.5">
                    Kanał: {{ order.source }}
                </div>
            </div>

            <!-- DANE KLIENTA / DOSTAWY -->
            <div
                v-if="order.phone || order.delivery_address || order.nip || order.notes"
                class="border-b-2 border-dashed border-black pb-2.5 mb-2.5 space-y-1 text-[11px]"
            >
                <div v-if="order.phone">
                    <span class="font-bold">TEL:</span> <span class="text-sm font-black">{{ order.phone }}</span>
                </div>
                <div v-if="order.delivery_address">
                    <span class="font-bold">ADRES:</span> {{ order.delivery_address }}
                </div>
                <div v-if="order.delivery_zone?.name">
                    <span class="font-bold">STREFA:</span> {{ order.delivery_zone.name }}
                </div>
                <div v-if="order.nip">
                    <span class="font-bold">NIP NABYWCY:</span> {{ order.nip }}
                </div>
                <div v-if="order.notes" class="border border-black p-1.5 mt-1 font-bold">
                    UWAGI: {{ order.notes }}
                </div>
            </div>

            <!-- POZYCJE ZAMÓWIENIA -->
            <div class="border-b-2 border-dashed border-black pb-2.5 mb-2.5">
                <div class="flex justify-between text-[10px] font-bold uppercase border-b border-black pb-1 mb-1.5">
                    <span>Pozycja</span>
                    <span>Wartość</span>
                </div>

                <div
                    v-for="item in order.items"
                    :key="item.id"
                    class="py-1.5 border-b border-dotted border-black/50 last:border-b-0"
                >
                    <div class="flex justify-between items-start gap-2 font-bold">
                        <span>
                            {{ item.quantity }}x {{ item.variant?.product?.name || 'Produkt' }}
                            <span v-if="item.variant?.size_name || item.variant?.name" class="font-normal">
                                ({{ item.variant.size_name || item.variant.name }})
                            </span>
                        </span>
                        <span class="shrink-0">{{ getItemLineTotal(item) }} zł</span>
                    </div>

                    <!-- WYBRANE OPCJE PRODUKTU (NP. MIĘSO, SOS) -->
                    <div
                        v-if="item.selected_options && item.selected_options.length > 0"
                        class="pl-3 mt-0.5 space-y-0.5 text-[11px]"
                    >
                        <div v-for="(opt, oIdx) in item.selected_options" :key="oIdx">
                            <span class="font-black">•</span>
                            <span v-if="opt.group_name"> {{ opt.group_name }}:</span>
                            <span class="font-bold"> {{ opt.name }}</span>
                            <span v-if="Number(opt.price || 0) > 0"> (+{{ Number(opt.price).toFixed(2) }} zł)</span>
                        </div>
                    </div>

                    <!-- MODYFIKATORY (DODATKI / USUNIĘCIA) -->
                    <div v-if="item.modifiers && item.modifiers.length > 0" class="pl-3 mt-0.5 space-y-0.5 text-[11px]">
                        <div v-for="mod in item.modifiers" :key="mod.id">
                            <span class="font-black">{{ mod.action === 'ADD' ? '+' : '-' }}</span>
                            {{ mod.ingredient?.name || 'Składnik' }}
                        </div>
                    </div>
                </div>
            </div>

            <!-- PODSUMOWANIE KWOTOWE -->
            <div class="space-y-1 text-[11px] border-b-2 border-dashed border-black pb-2.5 mb-2.5">
                <div v-if="deliveryCost > 0" class="flex justify-between">
                    <span>Koszt dostawy:</span>
                    <span>{{ deliveryCost.toFixed(2) }} zł</span>
                </div>
                <div v-if="packagingCost > 0" class="flex justify-between">
                    <span>Opakowanie:</span>
                    <span>{{ packagingCost.toFixed(2) }} zł</span>
                </div>
                <div v-if="discountAmount > 0" class="flex justify-between">
                    <span>Rabat:</span>
                    <span>-{{ discountAmount.toFixed(2) }} zł</span>
                </div>

                <div class="flex justify-between items-baseline text-base font-black pt-1">
                    <span>RAZEM:</span>
                    <span>{{ orderTotal }} zł</span>
                </div>
            </div>

            <!-- STATUS PŁATNOŚCI -->
            <div class="text-center border-b-2 border-dashed border-black pb-2.5 mb-2.5">
                <div class="text-[11px]">
                    Forma płatności: <strong>{{ paymentMethodLabel }}</strong>
                </div>
                <div
                    :class="isPaid ? 'bg-black text-white' : 'border-2 border-black text-black'"
                    class="mt-1.5 py-1 px-2 font-black text-sm uppercase tracking-wider"
                >
                    {{ isPaid ? 'OPŁACONE' : `DO ZAPŁATY: ${orderTotal} ZŁ` }}
                </div>
            </div>

            <!-- STOPKA -->
            <div class="text-center text-[10px] space-y-0.5">
                <div v-if="order.is_fiscalized" class="font-bold uppercase">
                    Zafiskalizowano{{ order.fiscal_receipt_number ? ` • Paragon #${order.fiscal_receipt_number}` : '' }}
                </div>
                <div v-else>Dokument niefiskalny — wydruk wewnętrzny</div>
                <div class="font-bold">Dziękujemy i zapraszamy ponownie!</div>
            </div>

        </div>
    </div>
</template>

<style>
@media print {
    @page {
        size: 80mm auto;
        margin: 0;
    }

    html, body {
        margin: 0 !important;
        padding: 0 !important;
        background: #ffffff !important;
        color: #000000 !important;
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }
}
</style>