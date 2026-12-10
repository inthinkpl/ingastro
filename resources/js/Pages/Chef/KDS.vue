<script setup>
import { computed, onMounted, onUnmounted } from 'vue';
import { useForm, router, Head, usePage } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import KdsHeader from './Partials/KdsHeader.vue';
import KdsOrderCard from './Partials/KdsOrderCard.vue';
import KdsSummaryBar from '@/Components/KdsSummaryBar.vue';
import DemoRoleSwitcher from '@/Components/DemoRoleSwitcher.vue';
import EcommercePauseButton from '@/Components/Erp/EcommercePauseButton.vue';
import { UtensilsCrossed } from 'lucide-vue-next';

const props = defineProps({
    orders: {
        type: Array,
        default: () => []
    }
});

const page = usePage();
const userRole = computed(() => page.props.auth?.role || page.props.auth?.user?.role);
const isChef = computed(() => userRole.value === 'chef');

const form = useForm({ status: '' });

const handleChangeStatus = ({ orderId, nextStatus }) => {
    form.status = nextStatus;
    form.patch(route('order.updateStatus', orderId), { preserveScroll: true });
};

const reloadOrders = () => {
    router.reload({ only: ['orders'], preserveScroll: true });
};

onMounted(() => {
    if (window.Echo) {
        window.Echo.channel('kds')
            .listen('.order.placed', reloadOrders)
            .listen('.order.status.updated', reloadOrders);
    }
});

onUnmounted(() => {
    if (window.Echo) {
        window.Echo.leaveChannel('kds');
    }
});
</script>

<template>
    <Head title="KDS - Monitor Kuchenny - Ingastro" />

    <AuthenticatedLayout :hide-sidebar="isChef">
        <div class="min-h-screen bg-slate-100 dark:bg-[#0B0F19] text-slate-800 dark:text-slate-300 p-6 pb-24 font-sans transition-colors duration-200">
            
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-2">
                <div class="flex-1">
                    <KdsHeader :active-orders-count="orders.length" :show-logout="isChef" />
                </div>

                <div class="shrink-0 mb-4 sm:mb-0 flex justify-end">
                    <EcommercePauseButton />
                </div>
            </div>

            <!-- PASEK ZBIORCZY DO ZROBIENIA ŁĄCZNIE -->
            <KdsSummaryBar :orders="orders" />

            <div v-if="orders.length === 0" class="flex flex-col items-center justify-center py-28 text-center space-y-3">
                <div class="h-16 w-16 rounded-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 flex items-center justify-center text-slate-400 dark:text-slate-600 shadow-sm transition-colors">
                    <UtensilsCrossed class="w-8 h-8" />
                </div>
                <p class="text-sm text-slate-500 dark:text-slate-400 font-medium">Brak aktywnych zamówień do realizacji. Kuchnia jest czysta!</p>
            </div>

            <div v-else class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-6">
                <KdsOrderCard 
                    v-for="order in orders" 
                    :key="order.id" 
                    :order="order"
                    :processing="form.processing"
                    @change-status="handleChangeStatus"
                />
            </div>

        </div>

        <DemoRoleSwitcher />
    </AuthenticatedLayout>
</template>