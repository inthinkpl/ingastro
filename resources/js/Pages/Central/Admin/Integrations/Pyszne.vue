<script setup>
import { Head, useForm } from '@inertiajs/vue3';
import { RefreshCw, Save, CheckCircle, AlertCircle } from 'lucide-vue-next';

const props = defineProps({
    integration: Object,
});

const form = useForm({
    restaurant_id: props.integration?.restaurant_id || '',
    api_key: props.integration?.api_key || '',
    api_secret: props.integration?.api_secret || '',
    is_active: !!props.integration?.is_active,
    auto_accept_orders: !!props.integration?.auto_accept_orders,
});

const pushForm = useForm({});

const submitSettings = () => {
    form.put('/super-admin/integracje/pyszne', {
        preserveScroll: true,
    });
};

const triggerPushMenu = () => {
    if (confirm('Czy na pewno chcesz wysłać aktualne Menu do Pyszne.pl?')) {
        pushForm.post('/super-admin/integracje/pyszne/push-menu', {
            preserveScroll: true,
        });
    }
};
</script>

<template>
    <Head title="Integracja Pyszne.pl - InGastro" />

    <div class="min-h-screen bg-slate-50 dark:bg-[#0B0F19] text-slate-800 dark:text-slate-300 p-6 lg:p-10 font-sans transition-colors duration-200">
        <div class="max-w-4xl mx-auto space-y-6">
            
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-black text-slate-900 dark:text-white tracking-tight">Integracja z Pyszne.pl</h1>
                    <p class="text-sm text-slate-500 dark:text-slate-400">Zarządzaj kluczami API oraz automatyczną synchronizacją menu.</p>
                </div>
                <button 
                    @click="triggerPushMenu" 
                    :disabled="pushForm.processing || !form.api_key" 
                    class="bg-amber-500 hover:bg-amber-400 text-slate-950 px-5 py-2.5 rounded-xl font-bold text-sm transition flex items-center justify-center space-x-2 disabled:opacity-50 shadow-lg shadow-amber-500/20 cursor-pointer shrink-0"
                >
                    <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': pushForm.processing }" />
                    <span>Szybki PUSH Menu</span>
                </button>
            </div>

            <!-- Karty Konfiguracji -->
            <div class="bg-white dark:bg-slate-900 rounded-2xl border border-slate-200 dark:border-slate-800 p-6 space-y-6 shadow-sm dark:shadow-xl transition-colors duration-200">
                <form @submit.prevent="submitSettings" class="space-y-4">
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-500 dark:text-slate-400 mb-1">ID Restauracji w Pyszne.pl</label>
                            <input 
                                type="text" 
                                v-model="form.restaurant_id" 
                                placeholder="np. REST-102938" 
                                class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-sm text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:ring-2 focus:ring-amber-500 focus:border-amber-500 focus:outline-none transition-colors" 
                                required 
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-bold uppercase text-slate-500 dark:text-slate-400 mb-1">Klucz API (API Key)</label>
                            <input 
                                type="password" 
                                v-model="form.api_key" 
                                placeholder="••••••••••••••••" 
                                class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-sm text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:ring-2 focus:ring-amber-500 focus:border-amber-500 focus:outline-none transition-colors" 
                                required 
                            />
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 dark:text-slate-400 mb-1">API Secret (Opcjonalnie)</label>
                        <input 
                            type="password" 
                            v-model="form.api_secret" 
                            placeholder="••••••••••••••••" 
                            class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-sm text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-500 focus:ring-2 focus:ring-amber-500 focus:border-amber-500 focus:outline-none transition-colors" 
                        />
                    </div>

                    <div class="pt-4 border-t border-slate-100 dark:border-slate-800 space-y-3">
                        <label class="flex items-center space-x-3 cursor-pointer select-none">
                            <input 
                                type="checkbox" 
                                v-model="form.is_active" 
                                class="w-4 h-4 text-amber-500 bg-slate-50 dark:bg-[#0B0F19] border-slate-300 dark:border-slate-700 rounded focus:ring-amber-500 focus:ring-offset-white dark:focus:ring-offset-slate-900" 
                            />
                            <span class="text-sm font-bold text-slate-900 dark:text-slate-200">Integracja aktywna</span>
                        </label>

                        <label class="flex items-center space-x-3 cursor-pointer select-none">
                            <input 
                                type="checkbox" 
                                v-model="form.auto_accept_orders" 
                                class="w-4 h-4 text-amber-500 bg-slate-50 dark:bg-[#0B0F19] border-slate-300 dark:border-slate-700 rounded focus:ring-amber-500 focus:ring-offset-white dark:focus:ring-offset-slate-900" 
                            />
                            <span class="text-sm font-bold text-slate-900 dark:text-slate-200">Automatycznie akceptuj i przesyłaj zamówienia na KDS</span>
                        </label>
                    </div>

                    <div class="pt-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 border-t border-slate-100 dark:border-slate-800">
                        <span class="text-xs text-slate-500 dark:text-slate-400" v-if="integration?.last_menu_synced_at">
                            Ostatni PUSH menu: <strong class="font-mono text-slate-700 dark:text-slate-300">{{ integration.last_menu_synced_at }}</strong>
                        </span>
                        <span class="text-xs text-slate-400 dark:text-slate-500" v-else>Menu nie było jeszcze synchronizowane.</span>

                        <button 
                            type="submit" 
                            :disabled="form.processing" 
                            class="w-full sm:w-auto bg-slate-900 hover:bg-slate-800 dark:bg-amber-500 dark:hover:bg-amber-400 text-white dark:text-slate-950 px-6 py-2.5 rounded-xl font-bold text-sm transition flex items-center justify-center space-x-2 cursor-pointer disabled:opacity-50 shadow-md dark:shadow-amber-500/20"
                        >
                            <Save class="w-4 h-4" />
                            <span>{{ form.processing ? 'Zapisywanie...' : 'Zapisz Ustawienia' }}</span>
                        </button>
                    </div>
                </form>
            </div>

        </div>
    </div>
</template>