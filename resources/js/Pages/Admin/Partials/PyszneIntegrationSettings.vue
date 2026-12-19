<script setup>
import { ref } from 'vue';
import { useForm } from '@inertiajs/vue3';
import axios from 'axios';
import { RefreshCw, Save, Share2, CheckCircle2, Code2, X } from 'lucide-vue-next';

const props = defineProps({
    integration: {
        type: Object,
        default: () => ({}),
    },
});

const form = useForm({
    restaurant_id: props.integration?.restaurant_id || '',
    api_key: props.integration?.api_key || '',
    api_secret: props.integration?.api_secret || '',
    is_active: Boolean(props.integration?.is_active),
    auto_accept_orders: Boolean(props.integration?.auto_accept_orders),
});

const pushForm = useForm({});
const isLoadingPreview = ref(false);
const jsonPreview = ref(null);

const submitSettings = () => {
    form.put(route('admin.integrations.pyszne.update'), {
        preserveScroll: true,
    });
};

const triggerPushMenu = () => {
    if (confirm('Czy na pewno chcesz wysłać aktualne Menu do Pyszne.pl?')) {
        pushForm.post(route('admin.integrations.pyszne.push'), {
            preserveScroll: true,
        });
    }
};

const loadPreviewJson = async () => {
    if (isLoadingPreview.value) return;
    isLoadingPreview.value = true;
    try {
        const res = await axios.get(route('admin.integrations.pyszne.preview'));
        jsonPreview.value = res.data?.json || '{}';
    } catch (e) {
        alert(e.response?.data?.message || 'Nie udało się wygenerować podglądu JSON menu.');
    } finally {
        isLoadingPreview.value = false;
    }
};
</script>

<template>
    <div class="space-y-6">
        <!-- NAGŁÓWEK SEKCJI -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 bg-white dark:bg-slate-900 p-6 rounded-3xl border border-slate-200 dark:border-slate-800 shadow-lg transition-colors">
            <div class="flex items-center space-x-4">
                <div class="p-3 bg-amber-500/10 text-amber-600 dark:text-amber-500 rounded-2xl border border-amber-500/20 shrink-0">
                    <Share2 class="w-6 h-6" />
                </div>
                <div>
                    <h2 class="text-sm font-black text-slate-900 dark:text-white uppercase tracking-wider">
                        Integracja Pyszne.pl (KDS & BOM)
                    </h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                        Konfiguracja połączenia API, automatyczny odbiór zamówień na KDS oraz synchronizacja karty dań PUSH Menu.
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 shrink-0">
                <button
                    type="button"
                    @click="loadPreviewJson"
                    :disabled="isLoadingPreview"
                    class="bg-slate-100 dark:bg-[#0B0F19] hover:bg-slate-200 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-700 px-4 py-2.5 rounded-xl font-bold text-xs uppercase tracking-wider transition flex items-center space-x-1.5 cursor-pointer disabled:opacity-50"
                >
                    <Code2 class="w-4 h-4 text-amber-500" />
                    <span>{{ isLoadingPreview ? 'Generowanie...' : 'Podgląd JSON' }}</span>
                </button>

                <button
                    type="button"
                    @click="triggerPushMenu"
                    :disabled="pushForm.processing || !form.api_key"
                    class="bg-amber-500 hover:bg-amber-400 text-slate-950 px-4 py-2.5 rounded-xl font-black text-xs uppercase tracking-wider transition flex items-center space-x-1.5 disabled:opacity-50 shadow-lg shadow-amber-500/20 cursor-pointer"
                >
                    <RefreshCw class="w-4 h-4" :class="{ 'animate-spin': pushForm.processing }" />
                    <span>Szybki PUSH Menu</span>
                </button>
            </div>
        </div>

        <!-- FORMULARZ USTAWIEŃ -->
        <div class="bg-white dark:bg-slate-900 rounded-3xl border border-slate-200 dark:border-slate-800 p-6 shadow-lg transition-colors">
            <form @submit.prevent="submitSettings" class="space-y-5">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                    <div>
                        <label class="block font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400 mb-1.5">
                            ID Restauracji w Pyszne.pl
                        </label>
                        <input
                            type="text"
                            v-model="form.restaurant_id"
                            placeholder="np. REST-102938"
                            class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white placeholder-slate-400 focus:border-amber-500 focus:outline-none transition-colors"
                            required
                        />
                        <span v-if="form.errors.restaurant_id" class="text-red-500 block mt-1">{{ form.errors.restaurant_id }}</span>
                    </div>

                    <div>
                        <label class="block font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400 mb-1.5">
                            Klucz API (API Key)
                        </label>
                        <input
                            type="password"
                            v-model="form.api_key"
                            placeholder="••••••••••••••••"
                            class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white placeholder-slate-400 focus:border-amber-500 focus:outline-none transition-colors"
                            required
                        />
                        <span v-if="form.errors.api_key" class="text-red-500 block mt-1">{{ form.errors.api_key }}</span>
                    </div>

                    <div class="md:col-span-2">
                        <label class="block font-bold uppercase tracking-wider text-slate-600 dark:text-slate-400 mb-1.5">
                            API Secret (Opcjonalnie)
                        </label>
                        <input
                            type="password"
                            v-model="form.api_secret"
                            placeholder="••••••••••••••••"
                            class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white placeholder-slate-400 focus:border-amber-500 focus:outline-none transition-colors"
                        />
                    </div>
                </div>

                <div class="pt-4 border-t border-slate-100 dark:border-slate-800 space-y-3">
                    <label class="flex items-center space-x-3 cursor-pointer select-none">
                        <input
                            type="checkbox"
                            v-model="form.is_active"
                            class="w-4 h-4 text-amber-500 bg-slate-50 dark:bg-[#0B0F19] border-slate-300 dark:border-slate-700 rounded focus:ring-amber-500"
                        />
                        <span class="text-xs font-bold text-slate-800 dark:text-slate-200">
                            Integracja aktywna
                        </span>
                    </label>

                    <label class="flex items-center space-x-3 cursor-pointer select-none">
                        <input
                            type="checkbox"
                            v-model="form.auto_accept_orders"
                            class="w-4 h-4 text-amber-500 bg-slate-50 dark:bg-[#0B0F19] border-slate-300 dark:border-slate-700 rounded focus:ring-amber-500"
                        />
                        <span class="text-xs font-bold text-slate-800 dark:text-slate-200">
                            Automatycznie przesyłaj zamówienia z Pyszne.pl na KDS Kuchni (z rozchodem BOM)
                        </span>
                    </label>
                </div>

                <div class="pt-4 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-4 border-t border-slate-100 dark:border-slate-800">
                    <div class="text-xs text-slate-500 dark:text-slate-400 flex items-center space-x-2">
                        <CheckCircle2 class="w-4 h-4 text-emerald-600 dark:text-emerald-400 shrink-0" v-if="integration?.last_menu_synced_at" />
                        <span v-if="integration?.last_menu_synced_at">
                            Ostatnia synchronizacja menu: <strong class="text-slate-700 dark:text-slate-300 font-mono">{{ integration.last_menu_synced_at }}</strong>
                        </span>
                        <span v-else>Menu nie było jeszcze synchronizowane.</span>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full sm:w-auto px-6 py-3 bg-gradient-to-r from-red-600 to-amber-500 hover:from-red-700 hover:to-amber-600 text-white font-bold rounded-xl text-xs uppercase tracking-wider shadow-lg transition flex items-center justify-center space-x-2 cursor-pointer disabled:opacity-50"
                    >
                        <Save class="w-4 h-4" />
                        <span>{{ form.processing ? 'Zapisywanie...' : 'Zapisz ustawienia Pyszne.pl' }}</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- PODGLĄD STRUKTURY JSON MENU -->
        <div
            v-if="jsonPreview"
            class="bg-slate-950 border border-slate-800 rounded-3xl p-5 space-y-3 shadow-xl"
        >
            <div class="flex items-center justify-between">
                <span class="text-xs font-black uppercase tracking-wider text-amber-400">
                    Podgląd struktury JSON karty dań (Pyszne.pl API)
                </span>
                <button
                    type="button"
                    @click="jsonPreview = null"
                    class="text-slate-400 hover:text-white p-1 cursor-pointer"
                >
                    <X class="w-4 h-4" />
                </button>
            </div>
            <pre class="text-[11px] font-mono text-emerald-300 overflow-x-auto max-h-80 p-3 bg-black/50 rounded-xl border border-slate-800">{{ jsonPreview }}</pre>
        </div>
    </div>
</template>