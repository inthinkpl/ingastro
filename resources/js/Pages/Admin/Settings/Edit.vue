<script setup>
import { useForm, usePage } from '@inertiajs/vue3';
import { Palette, Sun, Moon, Check, CheckCircle2, AlertCircle } from 'lucide-vue-next';

const page = usePage();

// Formularz pobiera aktualną wartość z powiązanych danych Inertii (SystemSetting)
const themeForm = useForm({
    theme_mode: page.props.storeSettings?.theme_mode || 'dark',
});

// Zapis wybranego motywu
const saveTheme = () => {
    themeForm.patch(route('admin.settings.updateTheme'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <div class="p-6 max-w-5xl mx-auto space-y-6 font-sans">
        
        <!-- NAGŁÓWEK SEKCI -->
        <div class="flex items-center space-x-3 border-b border-slate-200 dark:border-slate-800 pb-4">
            <div class="p-2.5 bg-amber-500/10 border border-amber-500/20 rounded-xl text-amber-600 dark:text-amber-500 shrink-0">
                <Palette class="w-6 h-6" />
            </div>
            <div>
                <h1 class="text-xl font-bold text-slate-900 dark:text-white">Wygląd Sklepu E-Commerce</h1>
                <p class="text-xs text-slate-500 dark:text-slate-400">Dostosuj motyw kolorystyczny witryny zamówień online widocznej dla klientów.</p>
            </div>
        </div>

        <!-- ALERTY POWIADOMIEŃ -->
        <Transition
            enter-active-class="transition ease-out duration-200"
            enter-from-class="opacity-0 -translate-y-1"
            enter-to-class="opacity-100 translate-y-0"
        >
            <div v-if="page.props.flash?.success" class="p-4 bg-emerald-500/10 border border-emerald-500/20 text-emerald-600 dark:text-emerald-400 rounded-2xl text-xs font-bold flex items-center space-x-2">
                <CheckCircle2 class="w-4 h-4 shrink-0" />
                <span>{{ page.props.flash.success }}</span>
            </div>
        </Transition>

        <!-- KARTA FORMULARZA MOTYWU -->
        <div class="bg-white dark:bg-slate-900 p-6 rounded-2xl border border-slate-200 dark:border-slate-800 shadow-sm space-y-6">
            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white mb-1">Domyślny Motyw Strony Sklepu</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400">Kliknij kartę, aby wybrać styl wizualny, który najlepiej pasuje do charakteru Twojego lokalu.</p>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                
                <!-- KARTA: MOTYW CIEMNY -->
                <div 
                    @click="themeForm.theme_mode = 'dark'"
                    :class="[
                        themeForm.theme_mode === 'dark' 
                            ? 'border-amber-500 ring-2 ring-amber-500/20 bg-slate-900' 
                            : 'border-slate-200 dark:border-slate-800 bg-slate-950/40 hover:border-slate-300 dark:hover:border-slate-700',
                        'p-5 rounded-2xl border cursor-pointer transition space-y-4 relative flex flex-col justify-between'
                    ]"
                >
                    <div class="flex justify-between items-center">
                        <div class="flex items-center space-x-2.5">
                            <Moon class="w-5 h-5 text-indigo-400 shrink-0" />
                            <span class="font-bold text-sm text-white">Motyw Ciemny (Dark)</span>
                        </div>
                        <div v-if="themeForm.theme_mode === 'dark'" class="h-5 w-5 bg-amber-500 text-slate-950 rounded-full flex items-center justify-center shrink-0">
                            <Check class="w-3.5 h-3.5 stroke-[3]" />
                        </div>
                    </div>

                    <!-- PODGLĄD MINIATURKI -->
                    <div class="bg-[#0B0F19] p-3 rounded-xl border border-slate-800 space-y-2 pointer-events-none">
                        <div class="h-2 w-1/3 bg-slate-700 rounded"></div>
                        <div class="grid grid-cols-2 gap-2">
                            <div class="h-8 bg-slate-800 rounded-lg"></div>
                            <div class="h-8 bg-slate-800 rounded-lg"></div>
                        </div>
                    </div>

                    <p class="text-[11px] text-slate-400">
                        Nocny, nowoczesny styl. Doskonały wybór dla pizzerii, burgerowni i lokali serwujących jedzenie wieczorami.
                    </p>
                </div>

                <!-- KARTA: MOTYW JASNY -->
                <div 
                    @click="themeForm.theme_mode = 'light'"
                    :class="[
                        themeForm.theme_mode === 'light' 
                            ? 'border-amber-500 ring-2 ring-amber-500/20 bg-slate-50' 
                            : 'border-slate-200 dark:border-slate-800 bg-slate-50/50 dark:bg-slate-950/20 hover:border-slate-300 dark:hover:border-slate-700',
                        'p-5 rounded-2xl border cursor-pointer transition space-y-4 relative flex flex-col justify-between'
                    ]"
                >
                    <div class="flex justify-between items-center">
                        <div class="flex items-center space-x-2.5">
                            <Sun class="w-5 h-5 text-amber-500 shrink-0" />
                            <span class="font-bold text-sm text-slate-900 dark:text-white">Motyw Jasny (Light)</span>
                        </div>
                        <div v-if="themeForm.theme_mode === 'light'" class="h-5 w-5 bg-amber-500 text-slate-950 rounded-full flex items-center justify-center shrink-0">
                            <Check class="w-3.5 h-3.5 stroke-[3]" />
                        </div>
                    </div>

                    <!-- PODGLĄD MINIATURKI -->
                    <div class="bg-white p-3 rounded-xl border border-slate-200 space-y-2 pointer-events-none">
                        <div class="h-2 w-1/3 bg-slate-300 rounded"></div>
                        <div class="grid grid-cols-2 gap-2">
                            <div class="h-8 bg-slate-100 rounded-lg"></div>
                            <div class="h-8 bg-slate-100 rounded-lg"></div>
                        </div>
                    </div>

                    <p class="text-[11px] text-slate-500 dark:text-slate-400">
                        Czysty, sterylny i klasyczny układ. Idealny dla bistro, kawiarni, pizzerii rodzinnych oraz restauracji obiadowych.
                    </p>
                </div>

            </div>

            <!-- PRZYCISK ZAPISU -->
            <div class="flex justify-end pt-4 border-t border-slate-200 dark:border-slate-800">
                <button 
                    type="button"
                    @click="saveTheme"
                    :disabled="themeForm.processing"
                    class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-bold py-2.5 px-6 rounded-xl text-xs uppercase tracking-wider transition cursor-pointer shadow-md disabled:opacity-50"
                >
                    {{ themeForm.processing ? 'Zapisywanie...' : 'Zapisz Wygląd Sklepu' }}
                </button>
            </div>
        </div>

    </div>
</template>