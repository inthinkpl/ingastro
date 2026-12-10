<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Edit2, XCircle, TrendingUp } from 'lucide-vue-next';

const props = defineProps({
    modules: Array,
    moduleBreakdown: Array,
    totalMrr: Number,
});

const isEditModuleModalOpen = ref(false);
const editModuleForm = useForm({
    id: '',
    name: '',
    description: '',
    price_monthly: 0,
    is_active: true,
});

const openEditModule = (mod) => {
    editModuleForm.id = mod.id;
    editModuleForm.name = mod.name;
    editModuleForm.description = mod.description || '';
    editModuleForm.price_monthly = mod.price_monthly;
    editModuleForm.is_active = !!mod.is_active;
    isEditModuleModalOpen.value = true;
};

const submitEditModule = () => {
    editModuleForm.put(route('central.admin.modules.update', editModuleForm.id), {
        onSuccess: () => isEditModuleModalOpen.value = false,
    });
};
</script>

<template>
    <div class="space-y-6 pt-4">
        <!-- ROZKŁAD MRR I ADOPCJI NA MODUŁY -->
        <div v-if="moduleBreakdown && moduleBreakdown.length" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
            <div class="flex items-center justify-between">
                <h3 class="text-sm font-black uppercase tracking-wider text-slate-800 flex items-center space-x-2">
                    <TrendingUp class="w-4 h-4 text-amber-500" />
                    <span>Przychód MRR i Adopcja Modułów (Płatne Lokale)</span>
                </h3>
                <span class="text-xs font-mono font-bold text-slate-500">Suma MRR: {{ totalMrr }} zł</span>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <div v-for="item in moduleBreakdown" :key="item.key" class="p-4 rounded-xl border border-slate-100 bg-slate-50/70 space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="font-bold text-xs text-slate-900 truncate pr-2">{{ item.name }}</span>
                        <span class="font-mono font-black text-xs text-amber-600 shrink-0">{{ item.module_mrr }} zł/m</span>
                    </div>
                    <div class="w-full h-2 bg-slate-200 rounded-full overflow-hidden">
                        <div class="h-full bg-amber-500 rounded-full transition-all" :style="{ width: `${item.adoption_percent}%` }"></div>
                    </div>
                    <div class="flex items-center justify-between text-[11px] text-slate-500">
                        <span>{{ item.paid_tenants }} płatnych lokali</span>
                        <span class="font-bold text-slate-700">{{ item.adoption_percent }}% bazy</span>
                    </div>
                </div>
            </div>
        </div>

        <!-- TABELA CENNIKA MODUŁÓW -->
        <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden shadow-sm">
            <table class="w-full text-left text-sm">
                <thead class="bg-slate-50 text-slate-500 border-b border-slate-200 uppercase text-xs font-bold tracking-wider">
                    <tr>
                        <th class="px-6 py-4">Klucz / Kod</th>
                        <th class="px-6 py-4">Nazwa Modułu</th>
                        <th class="px-6 py-4">Cena Mies. (Netto)</th>
                        <th class="px-6 py-4">Status</th>
                        <th class="px-6 py-4 text-right">Akcje</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="mod in modules" :key="mod.id" class="hover:bg-slate-50 transition">
                        <td class="px-6 py-4 font-mono font-bold text-slate-600">{{ mod.key }}</td>
                        <td class="px-6 py-4 font-bold text-slate-900">{{ mod.name }}</td>
                        <td class="px-6 py-4 font-mono font-bold text-amber-600">{{ mod.price_monthly }} zł</td>
                        <td class="px-6 py-4">
                            <span v-if="mod.is_active" class="px-3 py-1 bg-emerald-100 text-emerald-800 rounded-full text-xs font-bold uppercase">Aktywny</span>
                            <span v-else class="px-3 py-1 bg-red-100 text-red-800 rounded-full text-xs font-bold uppercase">Wyłączony</span>
                        </td>
                        <td class="px-6 py-4 text-right">
                            <button @click="openEditModule(mod)" class="p-2 text-blue-600 hover:bg-blue-50 rounded-lg transition cursor-pointer"><Edit2 class="w-4 h-4" /></button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>

    <!-- MODAL: EDYCJA MODUŁU -->
    <div v-if="isEditModuleModalOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/50 backdrop-blur-sm">
        <div class="bg-white rounded-2xl shadow-xl w-full max-w-md overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex justify-between items-center">
                <h3 class="font-black text-lg text-slate-900">Edycja Modułu Systemu</h3>
                <button @click="isEditModuleModalOpen = false"><XCircle class="w-5 h-5 text-slate-400 cursor-pointer" /></button>
            </div>
            <form @submit.prevent="submitEditModule" class="p-6 space-y-4">
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Nazwa Modułu</label>
                    <input type="text" v-model="editModuleForm.name" class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500" />
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Cena Miesięczna (Netto PLN)</label>
                    <input type="number" step="0.01" v-model="editModuleForm.price_monthly" class="w-full border-slate-200 rounded-xl text-sm font-mono focus:ring-amber-500 focus:border-amber-500" />
                </div>
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Opis dla Klienta</label>
                    <textarea v-model="editModuleForm.description" rows="3" class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"></textarea>
                </div>
                <label class="flex items-center space-x-2 cursor-pointer">
                    <input type="checkbox" v-model="editModuleForm.is_active" class="w-4 h-4 text-amber-500 border-slate-300 rounded focus:ring-amber-500">
                    <span class="text-sm font-bold text-slate-900">Moduł dostępny w ofercie</span>
                </label>
                <div class="pt-4 flex justify-end space-x-3">
                    <button type="button" @click="isEditModuleModalOpen = false" class="px-5 py-2 text-sm font-bold text-slate-600 hover:bg-slate-100 rounded-xl cursor-pointer">Anuluj</button>
                    <button type="submit" class="px-5 py-2 text-sm font-bold bg-amber-500 hover:bg-amber-400 text-slate-950 rounded-xl cursor-pointer" :disabled="editModuleForm.processing">Zapisz Cennik</button>
                </div>
            </form>
        </div>
    </div>
</template>