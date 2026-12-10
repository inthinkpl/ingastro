<script setup>
import { ref, computed } from 'vue';
import { router, Head } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { ShoppingBag, RefreshCw, Receipt, Printer, CheckCircle2, X, AlertCircle } from 'lucide-vue-next';

// Komponenty cząstkowe
import OrderStatsCards from './Partials/OrderStatsCards.vue';
import OrderFiltersPanel from './Partials/OrderFiltersPanel.vue';
import OrdersTable from './Partials/OrdersTable.vue';
import OrderDetailModal from './Partials/OrderDetailModal.vue';

const props = defineProps({
    orders: Object,
    filters: Object,
    stats: Object,
    fiscalConfig: {
        type: Object,
        default: () => ({
            mode: 'manual',
            bridge_url: 'http://localhost:9100/print',
            protocol: 'posnet',
        })
    }
});

// Stan filtrów
const filterForm = ref({
    preset_date: props.filters.preset_date || 'today',
    date_from: props.filters.date_from || '',
    date_to: props.filters.date_to || '',
    status: props.filters.status || 'all',
    type: props.filters.type || 'all',
    search: props.filters.search || '',
    sort_by: props.filters.sort_by || 'created_at',
    sort_dir: props.filters.sort_dir || 'desc'
});

// Modal ze szczegółami oraz modal fiskalizacji / wydruku paragonu
const selectedOrder = ref(null);
const isDetailModalOpen = ref(false);
const fiscalizingOrderId = ref(null);

const isFiscalModalOpen = ref(false);
const fiscalTargetOrder = ref(null);
const manualReceiptNumber = ref('');
const printThermalAfterFiscalize = ref(true);

const activeSelectedOrder = computed(() => {
    if (!selectedOrder.value) return null;
    const list = props.orders?.data || [];
    return list.find(o => o.id === selectedOrder.value.id) || selectedOrder.value;
});

const applyFilters = () => {
    router.get(route('admin.orders.index'), filterForm.value, {
        preserveState: true,
        preserveScroll: true
    });
};

const handleSetPresetDate = (preset) => {
    filterForm.value.preset_date = preset;
    filterForm.value.date_from = '';
    filterForm.value.date_to = '';
    applyFilters();
};

const handleCustomDateChange = () => {
    filterForm.value.preset_date = '';
    applyFilters();
};

const handleToggleSort = (column) => {
    if (filterForm.value.sort_by === column) {
        filterForm.value.sort_dir = filterForm.value.sort_dir === 'asc' ? 'desc' : 'asc';
    } else {
        filterForm.value.sort_by = column;
        filterForm.value.sort_dir = 'desc';
    }
    applyFilters();
};

const handleOpenDetails = (order) => {
    selectedOrder.value = order;
    isDetailModalOpen.value = true;
};

const handleUpdateOrderStatus = ({ orderId, status }) => {
    router.patch(route('admin.orders.update-status', orderId), {
        status: status
    }, {
        preserveScroll: true,
        onSuccess: () => {
            if (selectedOrder.value && selectedOrder.value.id === orderId) {
                selectedOrder.value.status = status;
            }
        }
    });
};

const openThermalReceipt = (orderId) => {
    window.open(route('order.printReceipt', orderId), '_blank', 'noopener,noreferrer');
};

// Otwiera modal fiskalizacji / wydruku zamiast przeglądarkowego window.prompt
const handleFiscalizeOrder = (order) => {
    const mode = props.fiscalConfig?.mode || 'manual';
    if (mode === 'disabled' || fiscalizingOrderId.value) return;

    fiscalTargetOrder.value = order;
    manualReceiptNumber.value = order.fiscal_receipt_number || '';
    printThermalAfterFiscalize.value = true;
    isFiscalModalOpen.value = true;
};

const closeFiscalModal = () => {
    if (fiscalizingOrderId.value) return;
    isFiscalModalOpen.value = false;
    fiscalTargetOrder.value = null;
    manualReceiptNumber.value = '';
};

const submitFiscalization = async () => {
    const order = fiscalTargetOrder.value;
    if (!order || fiscalizingOrderId.value) return;

    const mode = props.fiscalConfig?.mode || 'manual';

    if (order.is_fiscalized) {
        if (printThermalAfterFiscalize.value) {
            openThermalReceipt(order.id);
        }
        closeFiscalModal();
        return;
    }

    fiscalizingOrderId.value = order.id;

    try {
        if (mode === 'local_bridge') {
            const prepResponse = await axios.post(route('admin.orders.fiscalize', order.id), {
                action: 'prepare_bridge',
            });

            const bridgeResponse = await axios.post(prepResponse.data.bridge_url, prepResponse.data.payload, {
                timeout: 8000,
            });

            router.post(
                route('admin.orders.fiscalize', order.id),
                {
                    action: 'confirm',
                    fiscal_receipt_number: bridgeResponse.data?.receipt_number || null,
                },
                {
                    preserveScroll: true,
                    onSuccess: () => {
                        if (printThermalAfterFiscalize.value) {
                            openThermalReceipt(order.id);
                        }
                        isFiscalModalOpen.value = false;
                        fiscalTargetOrder.value = null;
                    },
                    onFinish: () => { fiscalizingOrderId.value = null; },
                }
            );
            return;
        }

        router.post(
            route('admin.orders.fiscalize', order.id),
            {
                action: 'confirm',
                fiscal_receipt_number: manualReceiptNumber.value.trim() || null,
            },
            {
                preserveScroll: true,
                onSuccess: () => {
                    if (printThermalAfterFiscalize.value) {
                        openThermalReceipt(order.id);
                    }
                    isFiscalModalOpen.value = false;
                    fiscalTargetOrder.value = null;
                },
                onFinish: () => { fiscalizingOrderId.value = null; },
            }
        );
    } catch (err) {
        const errorMsg = err.response?.data?.message || err.message || 'Brak połączenia z mostkiem drukarki fiskalnej';
        router.post(
            route('admin.orders.fiscalize', order.id),
            {
                action: 'confirm',
                fiscal_error: errorMsg,
            },
            {
                preserveScroll: true,
                onFinish: () => {
                    fiscalizingOrderId.value = null;
                    isFiscalModalOpen.value = false;
                },
            }
        );
    }
};
</script>

<template>
    <Head title="Menedżer Zamówień - Ingastro" />

    <AuthenticatedLayout>
        <div class="p-6 max-w-7xl mx-auto space-y-6 font-sans bg-slate-100 dark:bg-[#0B0F19] text-slate-800 dark:text-slate-300 min-h-screen transition-colors duration-200">
            
            <!-- NAGŁÓWEK -->
            <header class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 border-b border-slate-200 dark:border-slate-800 pb-4">
                <div class="flex items-center space-x-3">
                    <div class="h-10 w-10 rounded-2xl bg-red-500/10 dark:bg-red-600/10 border border-red-500/20 flex items-center justify-center text-red-600 dark:text-red-500">
                        <ShoppingBag class="w-6 h-6" />
                    </div>
                    <div>
                        <h1 class="text-xl font-black text-amber-600 dark:text-amber-500 uppercase tracking-wider">Menedżer & Lista Zamówień</h1>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Podgląd, filtrowanie oraz zarządzanie procesem kuchennym i dostawami.</p>
                    </div>
                </div>

                <button 
                    @click="applyFilters" 
                    class="bg-white dark:bg-slate-900 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-200 px-4 py-2.5 rounded-xl font-bold text-xs uppercase tracking-wider transition flex items-center space-x-2 border border-slate-200 dark:border-slate-800 cursor-pointer shadow-md dark:shadow-lg"
                >
                    <RefreshCw class="w-4 h-4 text-amber-500" />
                    <span>Odśwież Listę</span>
                </button>
            </header>

            <!-- KOMUNIKATY FLASH -->
            <div v-if="$page.props.flash?.success" class="bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-900 text-emerald-700 dark:text-emerald-400 p-3.5 rounded-2xl text-xs font-bold">
                {{ $page.props.flash.success }}
            </div>
            <div v-if="$page.props.flash?.error" class="bg-red-50 dark:bg-red-950/60 border border-red-200 dark:border-red-900 text-red-700 dark:text-red-400 p-3.5 rounded-2xl text-xs font-bold">
                {{ $page.props.flash.error }}
            </div>

            <!-- KARTY STATYSTYK -->
            <OrderStatsCards :stats="stats" />

            <!-- PANEL FILTRÓW -->
            <OrderFiltersPanel 
                v-model:filters="filterForm"
                @apply="applyFilters"
                @set-preset="handleSetPresetDate"
                @custom-date-change="handleCustomDateChange"
            />

            <!-- TABELA ZAMÓWIEŃ -->
            <OrdersTable 
                :orders="orders"
                :current-sort-by="filterForm.sort_by"
                :fiscal-config="fiscalConfig"
                :fiscalizing-order-id="fiscalizingOrderId"
                @toggle-sort="handleToggleSort"
                @open-details="handleOpenDetails"
                @fiscalize="handleFiscalizeOrder"
            />

            <!-- MODAL SZCZEGÓŁÓW ZAMÓWIENIA -->
            <OrderDetailModal 
                :is-open="isDetailModalOpen"
                :order="activeSelectedOrder"
                :fiscal-config="fiscalConfig"
                :fiscalizing-order-id="fiscalizingOrderId"
                @close="isDetailModalOpen = false"
                @update-status="handleUpdateOrderStatus"
                @fiscalize="handleFiscalizeOrder"
            />

            <!-- MODAL FISKALIZACJI I WYDRUKU PARAGONU / BONU 80MM -->
            <div
                v-if="isFiscalModalOpen && fiscalTargetOrder"
                class="fixed inset-0 bg-black/75 backdrop-blur-sm flex items-center justify-center p-4 z-50"
            >
                <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 w-full max-w-md shadow-2xl space-y-5">
                    <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
                        <div class="flex items-center space-x-2.5">
                            <div class="p-2 rounded-xl bg-amber-500/15 text-amber-500">
                                <Receipt class="w-5 h-5" />
                            </div>
                            <div>
                                <h3 class="text-sm font-black uppercase tracking-wider text-slate-900 dark:text-white">
                                    Paragon & Fiskalizacja
                                </h3>
                                <p class="text-[11px] text-slate-500 font-mono">
                                    Zamówienie #{{ fiscalTargetOrder.order_number || fiscalTargetOrder.id }}
                                </p>
                            </div>
                        </div>
                        <button
                            type="button"
                            @click="closeFiscalModal"
                            class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-1 cursor-pointer"
                        >
                            <X class="w-5 h-5" />
                        </button>
                    </div>

                    <!-- Podsumowanie kwoty i danych fiskalnych -->
                    <div class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-2xl p-4 space-y-2 text-xs">
                        <div class="flex justify-between">
                            <span class="text-slate-500">Kwota brutto:</span>
                            <span class="font-mono font-black text-amber-600 dark:text-amber-400 text-sm">
                                {{ Number(fiscalTargetOrder.total_price ?? fiscalTargetOrder.total ?? 0).toFixed(2) }} zł
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Płatność:</span>
                            <span class="font-bold uppercase text-slate-800 dark:text-slate-200">
                                {{ fiscalTargetOrder.payment_method || 'brak' }} ({{ fiscalTargetOrder.payment_status || 'nieopłacone' }})
                            </span>
                        </div>
                        <div v-if="fiscalTargetOrder.nip || fiscalTargetOrder.company_nip" class="flex justify-between">
                            <span class="text-slate-500">NIP nabywcy:</span>
                            <span class="font-mono font-black text-emerald-600 dark:text-emerald-400">
                                {{ fiscalTargetOrder.nip || fiscalTargetOrder.company_nip }}
                            </span>
                        </div>
                        <div class="flex justify-between">
                            <span class="text-slate-500">Tryb kasy:</span>
                            <span class="font-bold text-slate-700 dark:text-slate-300">
                                {{ fiscalConfig.mode === 'local_bridge' ? `Mostek LAN/USB (${fiscalConfig.protocol})` : 'Kasa zewnętrzna / Ręczny' }}
                            </span>
                        </div>
                    </div>

                    <!-- Informacja jeśli zamówienie jest już zafiskalizowane -->
                    <div
                        v-if="fiscalTargetOrder.is_fiscalized"
                        class="bg-emerald-50 dark:bg-emerald-950/50 border border-emerald-200 dark:border-emerald-800/60 rounded-2xl p-3.5 flex items-center space-x-2.5 text-xs text-emerald-700 dark:text-emerald-300 font-semibold"
                    >
                        <CheckCircle2 class="w-4 h-4 shrink-0 text-emerald-500" />
                        <span>
                            Zamówienie zostało już zafiskalizowane
                            <strong v-if="fiscalTargetOrder.fiscal_receipt_number" class="font-mono">
                                (nr {{ fiscalTargetOrder.fiscal_receipt_number }})
                            </strong>. Możesz wydrukować kopię bonu 80 mm.
                        </span>
                    </div>

                    <!-- Pole numeru paragonu w trybie ręcznym -->
                    <div v-else-if="fiscalConfig.mode === 'manual'" class="space-y-1.5">
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400">
                            Numer paragonu z kasy (opcjonalnie)
                        </label>
                        <input
                            v-model="manualReceiptNumber"
                            type="text"
                            placeholder="np. PAR/2026/0412"
                            class="w-full rounded-xl bg-slate-50 dark:bg-[#0B0F19] border border-slate-300 dark:border-slate-700 px-3.5 py-2.5 text-xs text-slate-900 dark:text-white focus:border-amber-500 focus:ring-amber-500"
                        />
                    </div>

                    <!-- Informacja dla mostka lokalnego -->
                    <div
                        v-else-if="fiscalConfig.mode === 'local_bridge'"
                        class="bg-amber-500/10 border border-amber-500/30 rounded-2xl p-3 text-xs text-amber-700 dark:text-amber-300 flex items-start space-x-2"
                    >
                        <AlertCircle class="w-4 h-4 shrink-0 mt-0.5 text-amber-500" />
                        <span>
                            System wyśle pozycje bezpośrednio na drukarkę fiskalną przez lokalny mostek (<span class="font-mono">{{ fiscalConfig.bridge_url }}</span>).
                        </span>
                    </div>

                    <!-- Opcja dodruku termicznego 80mm -->
                    <label v-if="!fiscalTargetOrder.is_fiscalized" class="flex items-center space-x-2.5 text-xs text-slate-700 dark:text-slate-300 cursor-pointer select-none">
                        <input
                            v-model="printThermalAfterFiscalize"
                            type="checkbox"
                            class="rounded border-slate-300 dark:border-slate-700 text-amber-500 focus:ring-amber-500"
                        />
                        <span>Otwórz również wydruk rachunku termicznego (80 mm)</span>
                    </label>

                    <!-- Przyciski akcji -->
                    <div class="flex flex-col sm:flex-row gap-2.5 pt-2">
                        <button
                            type="button"
                            @click="openThermalReceipt(fiscalTargetOrder.id)"
                            class="flex-1 bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-800 dark:text-slate-200 font-bold py-2.5 px-3 rounded-xl text-xs uppercase tracking-wider transition flex items-center justify-center space-x-1.5 cursor-pointer"
                        >
                            <Printer class="w-4 h-4 text-amber-500" />
                            <span>Drukuj 80mm</span>
                        </button>

                        <button
                            v-if="!fiscalTargetOrder.is_fiscalized"
                            type="button"
                            :disabled="Boolean(fiscalizingOrderId)"
                            @click="submitFiscalization"
                            class="flex-1 bg-amber-500 hover:bg-amber-400 disabled:opacity-50 text-slate-950 font-black py-2.5 px-3 rounded-xl text-xs uppercase tracking-wider transition shadow-lg shadow-amber-500/20 flex items-center justify-center space-x-1.5 cursor-pointer"
                        >
                            <Receipt class="w-4 h-4" />
                            <span>{{ fiscalizingOrderId ? 'Wysyłanie...' : 'Zafiskalizuj' }}</span>
                        </button>
                    </div>
                </div>
            </div>

        </div>
    </AuthenticatedLayout>
</template>