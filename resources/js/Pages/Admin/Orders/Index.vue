<script setup>
import { ref, computed } from 'vue';
import { router, Head } from '@inertiajs/vue3';
import axios from 'axios';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { ShoppingBag, RefreshCw } from 'lucide-vue-next';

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

// Modal ze szczegółami oraz stan fiskalizacji
const selectedOrder = ref(null);
const isDetailModalOpen = ref(false);
const fiscalizingOrderId = ref(null);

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

const handleFiscalizeOrder = async (order) => {
    const mode = props.fiscalConfig?.mode || 'manual';
    if (mode === 'disabled' || order.is_fiscalized || fiscalizingOrderId.value) return;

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
                    onFinish: () => { fiscalizingOrderId.value = null; },
                }
            );
            return;
        }

        const receiptNumber = mode === 'manual'
            ? window.prompt('Opcjonalnie wpisz numer paragonu z kasy (lub kliknij OK, aby oznaczyć):', '')
            : null;

        if (mode === 'manual' && receiptNumber === null) {
            fiscalizingOrderId.value = null;
            return;
        }

        router.post(
            route('admin.orders.fiscalize', order.id),
            {
                action: 'confirm',
                fiscal_receipt_number: receiptNumber || null,
            },
            {
                preserveScroll: true,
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
                onFinish: () => { fiscalizingOrderId.value = null; },
            }
        );
    }
};
</script>

<template>
    <Head title="Menedżer Zamówień - Savona Admin" />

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

        </div>
    </AuthenticatedLayout>
</template>