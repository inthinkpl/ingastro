<!-- resources/js/Pages/Admin/Settings/Appearance.vue -->
<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { Palette, Sun, Moon, Check, CheckCircle2 } from 'lucide-vue-next';
import { computed } from 'vue';

const page = usePage();

// Formularz inicjalizowany z bazy/propsów globalnych
const form = useForm({
    theme_mode: page.props.storeSettings?.theme_mode || 'dark',
});

const submitTheme = () => {
    form.patch(route('admin.settings.updateTheme'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <div class="p-6 max-w-4xl mx-auto space-y-6">
        <header class="flex items-center space-x-3 border-b border-slate-200 dark:border-slate-800 pb-4">
            <div class="p-2.5 bg-orange-500/10 border border-orange-500/20 rounded-xl text-orange-600 dark:text-orange-500">
                <Palette class="w-6 h-6" />
            </div>
            <div>
                <h1 class="text-xl font-bold text-slate-900 dark:text-white">Ustawienia Wyglądu Sklepu</h1>
                <p class="text-xs text-slate-500 dark:text-slate-400">Wybierz domyślny motyw wizualny witryny zamówień online.</p>
            </div>
        </header>

        <div v-if="page.props.flash?.success" class="p-4 bg-emerald-600 text-white rounded-xl text-xs font-bold flex items-center space-x-2">
            <CheckCircle2 class="w-4 h-4" />
            <span>{{ page.props.flash.success }}</span>
        </div>

        <form @submit.prevent="submitTheme" class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 space-y-6 shadow-sm">
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                
                <!-- OPCJA: DARK -->
                <div 
                    @click="form.theme_mode = 'dark'"
                    :class="[
                        form.theme_mode === 'dark' ? 'border-orange-500 ring-2 ring-orange-500/20 bg-slate-900' : 'border-slate-200 dark:border-slate-800 bg-slate-950/40',
                        'p-4 rounded-2xl border cursor-pointer transition space-y-3 relative'
                    ]"
                >
                    <div class="flex justify-between items-center">
                        <span class="font-bold text-sm text-white flex items-center space-x-2">
                            <Moon class="w-4 h-4 text-indigo-400" />
                            <span>Motyw Ciemny</span>
                        </span>
                        <div v-if="form.theme_mode === 'dark'" class="h-5 w-5 bg-orange-500 text-slate-950 rounded-full flex items-center justify-center">
                            <Check class="w-3.5 h-3.5 stroke-[3]" />
                        </div>
                    </div>
                    <p class="text-[11px] text-slate-400">Elegancki, ciemny wygląd rekomendowany dla pizzerii i lokali nocnych.</p>
                </div>

                <!-- OPCJA: LIGHT -->
                <div 
                    @click="form.theme_mode = 'light'"
                    :class="[
                        form.theme_mode === 'light' ? 'border-orange-500 ring-2 ring-orange-500/20 bg-slate-50' : 'border-slate-200 dark:border-slate-800 bg-slate-50/50',
                        'p-4 rounded-2xl border cursor-pointer transition space-y-3 relative'
                    ]"
                >
                    <div class="flex justify-between items-center">
                        <span class="font-bold text-sm text-slate-900 dark:text-white flex items-center space-x-2">
                            <Sun class="w-4 h-4 text-amber-500" />
                            <span>Motyw Jasny</span>
                        </span>
                        <div v-if="form.theme_mode === 'light'" class="h-5 w-5 bg-orange-500 text-slate-950 rounded-full flex items-center justify-center">
                            <Check class="w-3.5 h-3.5 stroke-[3]" />
                        </div>
                    </div>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Jasny, przejrzysty układ dla restauracji klasycznych oraz bistro.</p>
                </div>

            </div>

            <div class="flex justify-end pt-4 border-t border-slate-200 dark:border-slate-800">
                <button 
                    type="submit" 
                    :disabled="form.processing"
                    class="bg-orange-600 hover:bg-orange-500 text-white font-bold py-2.5 px-6 rounded-xl text-xs uppercase tracking-wider transition cursor-pointer shadow-md"
                >
                    Zapisz Motyw
                </button>
            </div>
        </form>
    </div>
</template>