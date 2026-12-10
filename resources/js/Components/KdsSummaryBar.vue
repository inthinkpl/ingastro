<script setup>
import { computed } from 'vue';
import { Flame } from 'lucide-vue-next';

const props = defineProps({
    orders: {
        type: Array,
        default: () => [],
    },
});

const aggregatedItems = computed(() => {
    const map = new Map();

    (props.orders || [])
        .filter((order) => ['nowe', 'w_przygotowaniu'].includes(order.status))
        .forEach((order) => {
            (order.items || []).forEach((item) => {
                const productName = item.variant?.product?.name || item.product_name || 'Pozycja';
                const sizeName = item.variant?.size_name || '';
                const key = `${productName}__${sizeName}`;

                if (!map.has(key)) {
                    map.set(key, {
                        key,
                        name: productName,
                        size: sizeName,
                        qty: 0,
                    });
                }

                map.get(key).qty += Number(item.quantity || 1);
            });
        });

    return Array.from(map.values()).sort((a, b) => b.qty - a.qty);
});
</script>

<template>
    <div
        v-if="aggregatedItems.length > 0"
        class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl px-4 py-3 mb-5 shadow-md flex flex-wrap items-center gap-2.5 transition-colors"
    >
        <div class="flex items-center gap-1.5 text-xs font-black uppercase tracking-wider text-amber-600 dark:text-amber-400 mr-1 shrink-0">
            <Flame class="w-4 h-4" />
            <span>Do zrobienia łącznie:</span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <span
                v-for="entry in aggregatedItems"
                :key="entry.key"
                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-xl bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 text-xs font-bold text-slate-800 dark:text-slate-100"
            >
                <span class="px-1.5 py-0.5 rounded-md bg-amber-500 text-slate-950 font-mono font-black text-[11px]">
                    {{ entry.qty }}×
                </span>
                <span>{{ entry.name }}</span>
                <span v-if="entry.size" class="text-slate-500 dark:text-slate-400 font-normal text-[11px]">
                    ({{ entry.size }})
                </span>
            </span>
        </div>
    </div>
</template>