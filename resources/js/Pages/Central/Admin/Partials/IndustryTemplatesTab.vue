<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { UtensilsCrossed, Copy, AlertTriangle, Sparkles, Layers } from 'lucide-vue-next';

const props = defineProps({
    industryTemplates: {
        type: Array,
        default: () => [],
    },
    tenants: {
        type: Array,
        default: () => [],
    },
});

const activeTenants = computed(() => (props.tenants || []).filter((t) => !t.archived_at));

const templateForm = useForm({
    tenant_id: '',
    template_key: 'pizzeria',
    wipe_existing: false,
});

const cloneForm = useForm({
    source_tenant_id: '',
    target_tenant_id: '',
    include_config: true,
    wipe_target: false,
});

const accentClasses = (accent) => {
    const map = {
        amber: 'border-amber-300 bg-amber-50/70 text-amber-900',
        orange: 'border-orange-300 bg-orange-50/70 text-orange-900',
        red: 'border-red-300 bg-red-50/70 text-red-900',
        emerald: 'border-emerald-300 bg-emerald-50/70 text-emerald-900',
    };
    return map[accent] || 'border-slate-300 bg-slate-50 text-slate-900';
};

const submitTemplate = () => {
    if (templateForm.wipe_existing && !confirm('Wyczyścić obecne menu docelowego lokalu przed wgraniem szablonu?')) {
        return;
    }
    templateForm.post(route('central.admin.templates.apply'), {
        preserveScroll: true,
    });
};

const submitClone = () => {
    if (cloneForm.wipe_target && !confirm('Wyczyścić obecne menu i ustawienia w lokalu docelowym przed klonowaniem?')) {
        return;
    }
    cloneForm.post(route('central.admin.templates.clone'), {
        preserveScroll: true,
    });
};
</script>

<template>
    <div class="space-y-6">
        <!-- KATALOG SZABLONÓW BRANŻOWYCH -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-5">
            <div>
                <h2 class="text-base font-black text-slate-900 flex items-center space-x-2">
                    <UtensilsCrossed class="w-4 h-4 text-amber-500" />
                    <span>Szablony branżowe menu</span>
                </h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Wybierz gotowy preset dla nowego lokalu: kategorie, przykładowe pozycje, stawki VAT i dodatki.
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                <button
                    v-for="tpl in industryTemplates"
                    :key="tpl.key"
                    type="button"
                    @click="templateForm.template_key = tpl.key"
                    class="text-left p-4 rounded-2xl border-2 transition cursor-pointer space-y-2"
                    :class="templateForm.template_key === tpl.key
                        ? accentClasses(tpl.accent)
                        : 'border-slate-200 bg-slate-50/50 hover:border-slate-300 text-slate-700'"
                >
                    <div class="flex items-center justify-between">
                        <span class="font-black text-sm">{{ tpl.name }}</span>
                        <Sparkles v-if="templateForm.template_key === tpl.key" class="w-4 h-4" />
                    </div>
                    <p class="text-[11px] leading-relaxed opacity-85">{{ tpl.description }}</p>
                    <div class="flex items-center gap-3 pt-1 text-[10px] font-mono font-bold opacity-75">
                        <span class="inline-flex items-center gap-1">
                            <Layers class="w-3 h-3" /> {{ tpl.categories_count }} kat.
                        </span>
                        <span>{{ tpl.products_count }} poz.</span>
                        <span>VAT {{ tpl.vat_default }}%</span>
                    </div>
                </button>
            </div>

            <form @submit.prevent="submitTemplate" class="flex flex-col md:flex-row md:items-end gap-4 pt-2 border-t border-slate-100">
                <div class="flex-1">
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                        Lokal docelowy
                    </label>
                    <select
                        v-model="templateForm.tenant_id"
                        class="w-full rounded-xl border-slate-200 bg-slate-50 text-sm text-slate-900 focus:border-amber-500 focus:ring-amber-500"
                        required
                    >
                        <option value="" disabled>Wybierz lokal...</option>
                        <option v-for="tenant in activeTenants" :key="tenant.id" :value="tenant.id">
                            {{ tenant.company_name || tenant.id }} ({{ tenant.id }})
                        </option>
                    </select>
                </div>

                <label class="inline-flex items-center space-x-2 text-xs font-semibold text-red-700 cursor-pointer pb-2.5 select-none">
                    <input
                        v-model="templateForm.wipe_existing"
                        type="checkbox"
                        class="rounded border-slate-300 text-red-600 focus:ring-red-500"
                    />
                    <span>Wyczyść istniejące menu przed wgraniem</span>
                </label>

                <button
                    type="submit"
                    :disabled="templateForm.processing || !templateForm.tenant_id"
                    class="px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-sm cursor-pointer disabled:opacity-50 shrink-0"
                >
                    {{ templateForm.processing ? 'Wgrywanie...' : 'Wgraj szablon' }}
                </button>
            </form>
        </div>

        <!-- KLONOWANIE LOKALU (MENU + KONFIGURACJA) -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-5">
            <div>
                <h2 class="text-base font-black text-slate-900 flex items-center space-x-2">
                    <Copy class="w-4 h-4 text-blue-500" />
                    <span>Klonowanie lokalu (franczyza / drugi punkt)</span>
                </h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Kopiuje kategorie, produkty oraz opcjonalnie ustawienia lokalu i strefy dostaw. Zamówienia, klienci i faktury <strong>nie są</strong> kopiowane.
                </p>
            </div>

            <form @submit.prevent="submitClone" class="space-y-4">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                            Lokal źródłowy (kopiuj Z)
                        </label>
                        <select
                            v-model="cloneForm.source_tenant_id"
                            class="w-full rounded-xl border-slate-200 bg-slate-50 text-sm text-slate-900 focus:border-blue-500 focus:ring-blue-500"
                            required
                        >
                            <option value="" disabled>Wybierz źródło...</option>
                            <option v-for="tenant in activeTenants" :key="tenant.id" :value="tenant.id">
                                {{ tenant.company_name || tenant.id }} ({{ tenant.id }})
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                            Lokal docelowy (wklej DO)
                        </label>
                        <select
                            v-model="cloneForm.target_tenant_id"
                            class="w-full rounded-xl border-slate-200 bg-slate-50 text-sm text-slate-900 focus:border-blue-500 focus:ring-blue-500"
                            required
                        >
                            <option value="" disabled>Wybierz cel...</option>
                            <option
                                v-for="tenant in activeTenants"
                                :key="tenant.id"
                                :value="tenant.id"
                                :disabled="tenant.id === cloneForm.source_tenant_id"
                            >
                                {{ tenant.company_name || tenant.id }} ({{ tenant.id }})
                            </option>
                        </select>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-6 pt-1">
                    <label class="inline-flex items-center space-x-2 text-xs font-semibold text-slate-700 cursor-pointer select-none">
                        <input
                            v-model="cloneForm.include_config"
                            type="checkbox"
                            class="rounded border-slate-300 text-blue-600 focus:ring-blue-500"
                        />
                        <span>Kopiuj też ustawienia, dodatki, stoliki i strefy dostaw</span>
                    </label>

                    <label class="inline-flex items-center space-x-2 text-xs font-semibold text-red-700 cursor-pointer select-none">
                        <input
                            v-model="cloneForm.wipe_target"
                            type="checkbox"
                            class="rounded border-slate-300 text-red-600 focus:ring-red-500"
                        />
                        <span>Wyczyść lokal docelowy przed klonowaniem</span>
                    </label>
                </div>

                <div v-if="cloneForm.wipe_target" class="p-3 rounded-xl bg-red-50 border border-red-200 text-red-800 text-xs flex items-center space-x-2">
                    <AlertTriangle class="w-4 h-4 shrink-0" />
                    <span>Uwaga: istniejące kategorie i produkty w lokalu docelowym zostaną trwale nadpisane.</span>
                </div>

                <div class="flex justify-end">
                    <button
                        type="submit"
                        :disabled="cloneForm.processing || !cloneForm.source_tenant_id || !cloneForm.target_tenant_id"
                        class="inline-flex items-center space-x-1.5 px-5 py-2.5 rounded-xl bg-blue-600 hover:bg-blue-700 text-white text-xs font-black uppercase tracking-wider transition shadow-sm cursor-pointer disabled:opacity-50"
                    >
                        <Copy class="w-4 h-4" />
                        <span>{{ cloneForm.processing ? 'Klonowanie...' : 'Sklonuj lokal' }}</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>