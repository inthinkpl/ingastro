<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { Palette, Sun, Moon, Check } from 'lucide-vue-next';

const page = usePage();

const form = useForm({
    theme_mode: page.props.storeSettings?.theme_mode || 'dark',
});

const submit = () => {
    form.patch(route('admin.settings.updateTheme'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-lg dark:shadow-xl space-y-6 transition-colors">
        <div class="flex items-center space-x-3 border-b border-slate-200 dark:border-slate-800 pb-4">
            <div class="p-2.5 bg-amber-500/10 border border-amber-500/20 rounded-xl text-amber-600 dark:text-amber-500 shrink-0">
                <Palette class="w-5 h-5" />
            </div>
            <div>
                <h3 class="text-base font-bold text-slate-900 dark:text-white uppercase tracking-wider">Wygląd Sklepu E-Commerce</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400">Wybierz motyw wizualny witryny zamówień online widocznej dla klientów.</p>
            </div>
        </div>

        <form @submit.prevent="submit" class="space-y-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                
                <!-- KARTA: MOTYW CIEMNY -->
                <div 
                    @click="form.theme_mode = 'dark'"
                    :class="[
                        form.theme_mode === 'dark' 
                            ? 'border-amber-500 ring-2 ring-amber-500/20 bg-amber-50/40 dark:bg-slate-900' 
                            : 'border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950/40 hover:border-slate-300 dark:hover:border-slate-700',
                        'p-5 rounded-2xl border cursor-pointer transition space-y-4 relative flex flex-col justify-between'
                    ]"
                >
                    <div class="flex justify-between items-center">
                        <div class="flex items-center space-x-2.5">
                            <Moon class="w-5 h-5 text-indigo-500 dark:text-indigo-400 shrink-0" />
                            <span class="font-bold text-sm text-slate-900 dark:text-white">Motyw Ciemny (Dark)</span>
                        </div>
                        <div v-if="form.theme_mode === 'dark'" class="h-5 w-5 bg-amber-500 text-slate-950 rounded-full flex items-center justify-center shrink-0">
                            <Check class="w-3.5 h-3.5 stroke-[3]" />
                        </div>
                    </div>

                    <div class="bg-[#0B0F19] p-3 rounded-xl border border-slate-800 space-y-2 pointer-events-none">
                        <div class="h-2 w-1/3 bg-slate-700 rounded"></div>
                        <div class="grid grid-cols-2 gap-2">
                            <div class="h-8 bg-slate-800 rounded-lg"></div>
                            <div class="h-8 bg-slate-800 rounded-lg"></div>
                        </div>
                    </div>

                    <p class="text-[11px] text-slate-600 dark:text-slate-400">
                        Nocny, nowoczesny styl. Doskonały wybór dla pizzerii, burgerowni i lokali serwujących jedzenie wieczorami.
                    </p>
                </div>

                <!-- KARTA: MOTYW JASNY -->
                <div 
                    @click="form.theme_mode = 'light'"
                    :class="[
                        form.theme_mode === 'light' 
                            ? 'border-amber-500 ring-2 ring-amber-500/20 bg-amber-50/40 dark:bg-slate-900' 
                            : 'border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-slate-950/40 hover:border-slate-300 dark:hover:border-slate-700',
                        'p-5 rounded-2xl border cursor-pointer transition space-y-4 relative flex flex-col justify-between'
                    ]"
                >
                    <div class="flex justify-between items-center">
                        <div class="flex items-center space-x-2.5">
                            <Sun class="w-5 h-5 text-amber-500 shrink-0" />
                            <span class="font-bold text-sm text-slate-900 dark:text-white">Motyw Jasny (Light)</span>
                        </div>
                        <div v-if="form.theme_mode === 'light'" class="h-5 w-5 bg-amber-500 text-slate-950 rounded-full flex items-center justify-center shrink-0">
                            <Check class="w-3.5 h-3.5 stroke-[3]" />
                        </div>
                    </div>

                    <div class="bg-white p-3 rounded-xl border border-slate-200 space-y-2 pointer-events-none shadow-sm">
                        <div class="h-2 w-1/3 bg-slate-300 rounded"></div>
                        <div class="grid grid-cols-2 gap-2">
                            <div class="h-8 bg-slate-100 rounded-lg"></div>
                            <div class="h-8 bg-slate-100 rounded-lg"></div>
                        </div>
                    </div>

                    <p class="text-[11px] text-slate-600 dark:text-slate-400">
                        Czysty, sterylny i klasyczny układ. Idealny dla bistro, kawiarni, pizzerii rodzinnych oraz restauracji obiadowych.
                    </p>
                </div>

            </div>

            <div class="pt-4 flex justify-end border-t border-slate-200 dark:border-slate-800">
                <button 
                    type="submit" 
                    :disabled="form.processing" 
                    class="bg-amber-500 hover:bg-amber-400 text-slate-950 px-6 py-2.5 rounded-xl font-bold text-xs uppercase tracking-wider transition cursor-pointer disabled:opacity-50 shadow-md shadow-amber-500/20"
                >
                    {{ form.processing ? 'Zapisywanie...' : 'Zapisz Wygląd Sklepu' }}
                </button>
            </div>
        </form>
    </div>
</template>