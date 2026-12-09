<script setup>
import { Pizza, Layers, Pencil, Trash2 } from 'lucide-vue-next';

defineProps({
    products: Array
});

defineEmits(['open-recipe', 'open-edit', 'delete']);

const getProductImage = (product) => {
    if (product?.image) {
        return product.image;
    }

    const path = product?.image_path;
    if (!path) {
        return null;
    }

    if (path.startsWith('http://') || path.startsWith('https://') || path.startsWith('/')) {
        return path;
    }

    return `/tenantasset/${path}`;
};
</script>

<template>
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl overflow-hidden shadow-xl dark:shadow-2xl transition-colors duration-200">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs border-collapse">
                <thead>
                    <tr class="bg-slate-50 dark:bg-[#0B0F19] border-b border-slate-200 dark:border-slate-800 text-slate-500 dark:text-slate-400 font-bold uppercase tracking-wider">
                        <th class="p-4 w-20">Zdjęcie</th>
                        <th class="p-4">Nazwa potrawy i warianty</th>
                        <th class="p-4">Kategoria / VAT</th>
                        <th class="p-4 hidden md:table-cell">Opis / Alergeny</th>
                        <th class="p-4 text-center w-24">Status</th>
                        <th class="p-4 text-center w-52">Akcje</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60">
                    <tr v-for="product in products" :key="product.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                        <!-- ZDJĘCIE -->
                        <td class="p-4">
                            <div class="h-12 w-12 rounded-2xl overflow-hidden bg-slate-100 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 flex items-center justify-center shrink-0">
                                <img 
                                    v-if="getProductImage(product)" 
                                    :src="getProductImage(product)" 
                                    :alt="product.name" 
                                    class="h-full w-full object-cover"
                                />
                                <Pizza v-else class="w-6 h-6 text-slate-400 dark:text-slate-600" />
                            </div>
                        </td>

                        <!-- NAZWA I WARIANTY Z GRAMATURĄ -->
                        <td class="p-4">
                            <div class="font-bold text-slate-900 dark:text-white text-sm">
                                {{ product.name }}
                            </div>
                            <div v-if="product.variants && product.variants.length > 0" class="flex flex-wrap gap-1 mt-1">
                                <span
                                    v-for="v in product.variants"
                                    :key="v.id"
                                    class="text-[10px] px-2 py-0.5 rounded-md bg-slate-100 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-300"
                                >
                                    {{ v.size_name }}<span v-if="v.weight" class="text-slate-400"> ({{ v.weight }})</span>: <strong class="text-amber-600 dark:text-amber-400 font-mono">{{ v.price }} zł</strong>
                                </span>
                            </div>
                        </td>

                        <!-- KATEGORIA I STAWKA VAT -->
                        <td class="p-4">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="bg-slate-100 dark:bg-[#0B0F19] px-2.5 py-1 border border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 rounded-lg uppercase text-[10px] font-bold">
                                    {{ product.category }}
                                </span>
                                <span class="bg-slate-100 dark:bg-slate-800 px-2 py-1 border border-slate-200 dark:border-slate-700 text-slate-600 dark:text-slate-300 rounded-lg font-mono text-[10px] font-bold">
                                    {{ Number(product.vat_rate ?? 8) }}% ({{ product.fiscal_ptu || 'B' }})
                                </span>
                            </div>
                        </td>

                        <!-- OPIS I ALERGENY -->
                        <td class="p-4 text-slate-500 dark:text-slate-400 max-w-xs hidden md:table-cell text-[11px] space-y-1">
                            <div class="truncate">{{ product.description || 'Brak opisu potrawy.' }}</div>
                            <div v-if="product.allergens" class="text-[10px] text-amber-600 dark:text-amber-400 truncate">
                                <span class="font-bold uppercase">Alergeny:</span> {{ product.allergens }}
                            </div>
                        </td>

                        <!-- STATUS -->
                        <td class="p-4 text-center">
                            <span 
                                :class="product.is_active 
                                    ? 'bg-emerald-100 text-emerald-800 border-emerald-300 dark:bg-emerald-950/80 dark:text-emerald-400 dark:border-emerald-900' 
                                    : 'bg-red-100 text-red-800 border-red-300 dark:bg-red-950/80 dark:text-red-400 dark:border-red-900'"
                                class="text-[9px] px-2.5 py-1 rounded-full border font-bold uppercase tracking-wider"
                            >
                                {{ product.is_active ? 'Aktywny' : 'Ukryty' }}
                            </span>
                        </td>

                        <!-- AKCJE -->
                        <td class="p-4 text-center">
                            <div class="flex justify-center items-center space-x-1.5">
                                <!-- BOM -->
                                <button 
                                    @click="$emit('open-recipe', product)"
                                    class="bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 dark:bg-[#0B0F19] dark:hover:bg-emerald-950 dark:text-emerald-400 dark:border-slate-800 dark:hover:border-emerald-900 px-2.5 py-1.5 rounded-xl text-[10px] font-bold uppercase transition flex items-center space-x-1 cursor-pointer"
                                    title="Zarządzaj surowcami zużywanymi przez to danie"
                                >
                                    <Layers class="w-3.5 h-3.5" />
                                    <span>BOM</span>
                                </button>

                                <!-- EDYTUJ -->
                                <button 
                                    @click="$emit('open-edit', product)"
                                    class="bg-slate-100 hover:bg-amber-500 text-slate-700 hover:text-slate-950 border border-slate-200 dark:bg-slate-800 dark:hover:bg-amber-600 dark:text-slate-200 dark:hover:text-white dark:border-slate-700 px-2.5 py-1.5 rounded-xl text-[10px] font-bold uppercase transition flex items-center space-x-1 cursor-pointer"
                                >
                                    <Pencil class="w-3.5 h-3.5" />
                                    <span>Edytuj</span>
                                </button>

                                <!-- USUŃ -->
                                <button 
                                    @click="$emit('delete', product.id)"
                                    class="bg-red-50 hover:bg-red-100 text-red-600 border border-red-200 dark:bg-[#0B0F19] dark:hover:bg-red-950 dark:text-red-400 dark:border-slate-800 dark:hover:border-red-900 px-2.5 py-1.5 rounded-xl text-[10px] font-bold uppercase transition flex items-center space-x-1 cursor-pointer"
                                >
                                    <Trash2 class="w-3.5 h-3.5" />
                                    <span>Usuń</span>
                                </button>
                            </div>
                        </td>
                    </tr>

                    <tr v-if="products.length === 0">
                        <td colspan="6" class="p-10 text-center italic text-slate-400 dark:text-slate-500">
                            Brak pozycji w menu lokalu. Dodaj pierwszą potrawę, aby rozpocząć!
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>