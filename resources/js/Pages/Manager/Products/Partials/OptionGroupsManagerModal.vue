<script setup>
import { ref, computed } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import { X, Plus, Trash2, Edit3, ListChecks, Check, Search, Pizza } from 'lucide-vue-next';

const props = defineProps({
    isOpen: { type: Boolean, default: false },
    optionGroups: { type: Array, default: () => [] },
    products: { type: Array, default: () => [] }
});

const emit = defineEmits(['close']);

const editingGroupId = ref(null);
const productSearch = ref('');
const productCategoryFilter = ref('Wszystko');

const form = useForm({
    name: '',
    selection_type: 'single',
    is_required: true,
    min_selections: 1,
    max_selections: null,
    sort_order: 0,
    is_active: true,
    options: [
        { name: '', price_modifier: 0, sort_order: 0, is_active: true },
        { name: '', price_modifier: 0, sort_order: 1, is_active: true }
    ],
    product_ids: []
});

const availableCategories = computed(() => {
    const cats = (props.products || []).map(p => p.category).filter(Boolean);
    return ['Wszystko', ...new Set(cats)];
});

const filteredProducts = computed(() => {
    return (props.products || []).filter(p => {
        const matchesCat = productCategoryFilter.value === 'Wszystko' || p.category === productCategoryFilter.value;
        const matchesQuery = !productSearch.value.trim() ||
            p.name.toLowerCase().includes(productSearch.value.trim().toLowerCase());
        return matchesCat && matchesQuery;
    });
});

// Pobiera ID produktów przypisanych do danej grupy (działa zarówno z group.products jak i product.option_groups)
const getAssignedProductIdsForGroup = (group) => {
    if (Array.isArray(group.products) && group.products.length > 0) {
        return group.products.map(p => Number(p.id));
    }
    return (props.products || [])
        .filter(p => (p.option_groups || []).some(g => Number(g.id) === Number(group.id)))
        .map(p => Number(p.id));
};

const toggleProductAssignment = (productId) => {
    const id = Number(productId);
    const idx = form.product_ids.indexOf(id);
    if (idx !== -1) {
        form.product_ids.splice(idx, 1);
    } else {
        form.product_ids.push(id);
    }
};

const toggleAllFilteredProducts = () => {
    const filteredIds = filteredProducts.value.map(p => Number(p.id));
    const allSelected = filteredIds.length > 0 && filteredIds.every(id => form.product_ids.includes(id));

    if (allSelected) {
        form.product_ids = form.product_ids.filter(id => !filteredIds.includes(id));
    } else {
        const merged = new Set([...form.product_ids, ...filteredIds]);
        form.product_ids = [...merged];
    }
};

const resetForm = () => {
    editingGroupId.value = null;
    productSearch.value = '';
    productCategoryFilter.value = 'Wszystko';
    form.reset();
    form.clearErrors();
    form.name = '';
    form.selection_type = 'single';
    form.is_required = true;
    form.min_selections = 1;
    form.max_selections = null;
    form.sort_order = 0;
    form.is_active = true;
    form.options = [
        { name: '', price_modifier: 0, sort_order: 0, is_active: true },
        { name: '', price_modifier: 0, sort_order: 1, is_active: true }
    ];
    form.product_ids = [];
};

const addOptionRow = () => {
    form.options.push({
        name: '',
        price_modifier: 0,
        sort_order: form.options.length,
        is_active: true
    });
};

const removeOptionRow = (idx) => {
    if (form.options.length > 1) {
        form.options.splice(idx, 1);
    }
};

const startEditGroup = (group) => {
    editingGroupId.value = group.id;
    form.clearErrors();
    form.name = group.name;
    form.selection_type = group.selection_type || 'single';
    form.is_required = Boolean(group.is_required);
    form.min_selections = Number(group.min_selections ?? (group.is_required ? 1 : 0));
    form.max_selections = group.max_selections ? Number(group.max_selections) : null;
    form.sort_order = Number(group.sort_order ?? 0);
    form.is_active = Boolean(group.is_active);
    form.options = (group.options || []).map((o, idx) => ({
        id: o.id,
        name: o.name,
        price_modifier: parseFloat(o.price_modifier || 0),
        sort_order: Number(o.sort_order ?? idx),
        is_active: Boolean(o.is_active ?? true)
    }));
    form.product_ids = getAssignedProductIdsForGroup(group);

    if (form.options.length === 0) {
        addOptionRow();
    }
};

const submitGroup = () => {
    if (form.selection_type === 'single') {
        form.max_selections = 1;
        form.min_selections = form.is_required ? 1 : 0;
    } else {
        form.min_selections = form.is_required ? Math.max(1, Number(form.min_selections || 1)) : 0;
    }

    if (editingGroupId.value) {
        form.put(route('manager.option_groups.update', editingGroupId.value), {
            preserveScroll: true,
            onSuccess: () => resetForm()
        });
    } else {
        form.post(route('manager.option_groups.store'), {
            preserveScroll: true,
            onSuccess: () => resetForm()
        });
    }
};

const deleteGroup = (group) => {
    if (confirm(`Usunąć szablon opcji "${group.name}"? Zostanie on odpięty od produktów.`)) {
        router.delete(route('manager.option_groups.destroy', group.id), {
            preserveScroll: true,
            onSuccess: () => {
                if (editingGroupId.value === group.id) resetForm();
            }
        });
    }
};

const applyQuickTemplate = (type) => {
    if (type === 'meat') {
        form.name = 'Wybór mięsa';
        form.selection_type = 'single';
        form.is_required = true;
        form.options = [
            { name: 'Kurczak', price_modifier: 0, sort_order: 0, is_active: true },
            { name: 'Wołowina', price_modifier: 2.00, sort_order: 1, is_active: true },
            { name: 'Mieszane (Kurczak + Wołowina)', price_modifier: 1.00, sort_order: 2, is_active: true }
        ];
    } else if (type === 'sauce') {
        form.name = 'Wybór sosu';
        form.selection_type = 'single';
        form.is_required = true;
        form.options = [
            { name: 'Łagodny (czosnkowy)', price_modifier: 0, sort_order: 0, is_active: true },
            { name: 'Ostry', price_modifier: 0, sort_order: 1, is_active: true },
            { name: 'Mieszany', price_modifier: 0, sort_order: 2, is_active: true }
        ];
    }
};
</script>

<template>
    <div v-if="isOpen" class="fixed inset-0 bg-slate-900/60 dark:bg-black/80 backdrop-blur-sm flex items-center justify-center p-4 z-50">
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 w-full max-w-5xl shadow-2xl space-y-5 max-h-[92vh] overflow-y-auto">
            
            <!-- NAGŁÓWEK -->
            <div class="border-b border-slate-100 dark:border-slate-800 pb-3 flex justify-between items-center sticky top-0 bg-white dark:bg-slate-900 z-10">
                <div class="flex items-center space-x-2">
                    <ListChecks class="w-5 h-5 text-amber-500" />
                    <div>
                        <h3 class="text-xs font-black text-amber-600 dark:text-amber-500 uppercase tracking-widest">
                            Grupy Opcji Wyboru (np. Mięso, Sosy, Pieczywo)
                        </h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">
                            Utwórz szablony opcji obowiązkowych lub opcjonalnych i przypisz je jednocześnie do wybranych produktów z menu.
                        </p>
                    </div>
                </div>
                <button type="button" @click="emit('close')" class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-1 cursor-pointer">
                    <X class="w-5 h-5" />
                </button>
            </div>

            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 text-xs">
                
                <!-- LEWA KOLUMNA: FORMULARZ TWORZENIA / EDYCJI + PRZYPISANIE PRODUKTÓW -->
                <form @submit.prevent="submitGroup" class="lg:col-span-7 space-y-4 bg-slate-50 dark:bg-[#0B0F19] p-4 rounded-2xl border border-slate-200 dark:border-slate-800">
                    <div class="flex items-center justify-between">
                        <span class="font-black uppercase text-slate-800 dark:text-white">
                            {{ editingGroupId ? 'Edytuj grupę opcji' : 'Nowa grupa opcji' }}
                        </span>
                        <div v-if="!editingGroupId" class="flex items-center gap-1.5">
                            <button type="button" @click="applyQuickTemplate('meat')" class="px-2 py-1 rounded-lg bg-amber-500/15 text-amber-600 dark:text-amber-400 font-bold text-[10px] hover:bg-amber-500/25 cursor-pointer">
                                + Szablon Mięso
                            </button>
                            <button type="button" @click="applyQuickTemplate('sauce')" class="px-2 py-1 rounded-lg bg-amber-500/15 text-amber-600 dark:text-amber-400 font-bold text-[10px] hover:bg-amber-500/25 cursor-pointer">
                                + Szablon Sosy
                            </button>
                        </div>
                        <button v-else type="button" @click="resetForm" class="text-[11px] text-amber-500 font-bold uppercase cursor-pointer">
                            + Anuluj edycję
                        </button>
                    </div>

                    <div>
                        <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">Nazwa grupy (widoczna dla klienta)</label>
                        <input
                            v-model="form.name"
                            type="text"
                            placeholder="np. Wybór mięsa, Wybór sosu, Rodzaj bułki"
                            class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-medium focus:border-amber-500 focus:outline-none"
                            required
                        />
                        <span v-if="form.errors.name" class="text-red-500 mt-1 block">{{ form.errors.name }}</span>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">Tryb wyboru</label>
                            <select
                                v-model="form.selection_type"
                                class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-medium focus:border-amber-500 focus:outline-none cursor-pointer"
                            >
                                <option value="single">Pojedynczy wybór (1 opcja)</option>
                                <option value="multiple">Wielokrotny wybór (wiele opcji)</option>
                            </select>
                        </div>

                        <div class="flex flex-col justify-center">
                            <label class="flex items-center space-x-2 cursor-pointer mt-4">
                                <input
                                    type="checkbox"
                                    v-model="form.is_required"
                                    class="rounded border-slate-300 dark:border-slate-700 text-amber-500 focus:ring-0 h-4 w-4 cursor-pointer"
                                />
                                <span class="font-bold text-slate-800 dark:text-slate-200 uppercase">Wymagane przed dodaniem</span>
                            </label>
                        </div>
                    </div>

                    <div v-if="form.selection_type === 'multiple'" class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">Min. wyborów</label>
                            <input
                                v-model.number="form.min_selections"
                                type="number"
                                min="0"
                                class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-2 text-slate-900 dark:text-white"
                            />
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">Maks. wyborów (opcjonalnie)</label>
                            <input
                                v-model.number="form.max_selections"
                                type="number"
                                min="1"
                                placeholder="Bez limitu"
                                class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-2 text-slate-900 dark:text-white"
                            />
                        </div>
                    </div>

                    <!-- POZYCJE W GRUPIE -->
                    <div class="space-y-2 border-t border-slate-200 dark:border-slate-800 pt-3">
                        <label class="block font-bold text-amber-600 dark:text-amber-500 uppercase">Dostępne opcje w tej grupie</label>

                        <div v-for="(opt, idx) in form.options" :key="idx" class="flex items-center gap-2">
                            <input
                                v-model="opt.name"
                                type="text"
                                placeholder="Nazwa opcji (np. Kurczak, Sos ostry)"
                                class="flex-1 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-2 text-slate-900 dark:text-white focus:outline-none"
                                required
                            />
                            <div class="w-28 relative">
                                <input
                                    v-model.number="opt.price_modifier"
                                    type="number"
                                    step="0.01"
                                    placeholder="0.00"
                                    class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl p-2 pr-6 text-right font-mono font-bold text-amber-600 dark:text-amber-400 focus:outline-none"
                                />
                                <span class="absolute right-2 top-2 text-[10px] text-slate-400 font-bold">zł</span>
                            </div>
                            <button
                                type="button"
                                @click="removeOptionRow(idx)"
                                :disabled="form.options.length <= 1"
                                class="p-1.5 text-slate-400 hover:text-red-500 disabled:opacity-25 cursor-pointer"
                            >
                                <Trash2 class="w-4 h-4" />
                            </button>
                        </div>

                        <button
                            type="button"
                            @click="addOptionRow"
                            class="w-full border border-dashed border-slate-300 dark:border-slate-700 hover:border-amber-500 text-slate-600 dark:text-slate-400 py-2 rounded-xl font-bold uppercase flex items-center justify-center gap-1 cursor-pointer"
                        >
                            <Plus class="w-3.5 h-3.5 text-amber-500" />
                            <span>Dodaj kolejną opcję</span>
                        </button>
                    </div>

                    <!-- PRZYPISANIE DO WIELU PRODUKTÓW -->
                    <div v-if="products.length > 0" class="space-y-2.5 border-t border-slate-200 dark:border-slate-800 pt-3">
                        <div class="flex items-center justify-between gap-2">
                            <label class="font-bold text-slate-700 dark:text-slate-300 uppercase flex items-center gap-1.5">
                                <Pizza class="w-3.5 h-3.5 text-amber-500" />
                                <span>Przypisz do produktów ({{ form.product_ids.length }} / {{ products.length }})</span>
                            </label>

                            <button
                                type="button"
                                @click="toggleAllFilteredProducts"
                                class="text-[10px] font-bold uppercase text-amber-600 dark:text-amber-400 hover:underline cursor-pointer"
                            >
                                Zaznacz / Odznacz widoczne
                            </button>
                        </div>

                        <!-- Wyszukiwarka i filtr kategorii -->
                        <div class="flex flex-col sm:flex-row gap-2">
                            <div class="relative flex-1">
                                <Search class="w-3.5 h-3.5 text-slate-400 absolute left-2.5 top-2.5" />
                                <input
                                    v-model="productSearch"
                                    type="text"
                                    placeholder="Szukaj dania..."
                                    class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl py-1.5 pl-8 pr-3 text-slate-900 dark:text-white focus:border-amber-500 focus:outline-none"
                                />
                            </div>

                            <select
                                v-model="productCategoryFilter"
                                class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl px-2.5 py-1.5 text-slate-700 dark:text-slate-300 font-medium focus:border-amber-500 focus:outline-none cursor-pointer"
                            >
                                <option v-for="cat in availableCategories" :key="cat" :value="cat">
                                    {{ cat }}
                                </option>
                            </select>
                        </div>

                        <!-- Lista checkboxów produktów -->
                        <div class="max-h-40 overflow-y-auto grid grid-cols-1 sm:grid-cols-2 gap-1.5 p-2 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-xl">
                            <label
                                v-for="prod in filteredProducts"
                                :key="prod.id"
                                :class="form.product_ids.includes(Number(prod.id))
                                    ? 'bg-amber-500/10 border-amber-500/50 text-slate-900 dark:text-white'
                                    : 'border-transparent hover:bg-slate-50 dark:hover:bg-slate-800/60 text-slate-600 dark:text-slate-400'"
                                class="flex items-center justify-between gap-2 px-2.5 py-1.5 rounded-lg border cursor-pointer transition"
                            >
                                <div class="flex items-center gap-2 min-w-0">
                                    <input
                                        type="checkbox"
                                        :checked="form.product_ids.includes(Number(prod.id))"
                                        @change="toggleProductAssignment(prod.id)"
                                        class="rounded border-slate-300 dark:border-slate-700 text-amber-500 focus:ring-0 h-3.5 w-3.5 cursor-pointer shrink-0"
                                    />
                                    <span class="truncate font-semibold text-[11px]">{{ prod.name }}</span>
                                </div>
                                <span v-if="prod.category" class="text-[9px] uppercase text-slate-400 shrink-0">
                                    {{ prod.category }}
                                </span>
                            </label>
                        </div>
                    </div>

                    <button
                        type="submit"
                        :disabled="form.processing"
                        class="w-full bg-gradient-to-r from-red-600 to-amber-500 hover:from-red-700 hover:to-amber-600 text-white font-black py-3 rounded-xl uppercase tracking-wider shadow-lg cursor-pointer disabled:opacity-50"
                    >
                        {{ form.processing ? 'Zapisywanie...' : (editingGroupId ? 'Zaktualizuj Grupę i Przypisania' : 'Zapisz Szablon Grupy') }}
                    </button>
                </form>

                <!-- PRAWA KOLUMNA: LISTA ISTNIEJĄCYCH SZABLONÓW -->
                <div class="lg:col-span-5 space-y-3">
                    <h4 class="font-black uppercase text-slate-600 dark:text-slate-400">
                        Zapisane szablony ({{ optionGroups.length }})
                    </h4>

                    <div v-if="optionGroups.length === 0" class="p-6 text-center rounded-2xl border border-dashed border-slate-300 dark:border-slate-800 text-slate-500">
                        Brak zdefiniowanych grup opcji. Utwórz pierwszą po lewej stronie (np. Wybór mięsa lub Wybór sosu).
                    </div>

                    <div v-else class="space-y-2.5 max-h-[560px] overflow-y-auto pr-1">
                        <div
                            v-for="group in optionGroups"
                            :key="group.id"
                            :class="editingGroupId === group.id ? 'border-amber-500 ring-1 ring-amber-500/40' : 'border-slate-200 dark:border-slate-800'"
                            class="bg-slate-50 dark:bg-[#0B0F19] border rounded-2xl p-3.5 space-y-2 transition"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="font-black text-slate-900 dark:text-white text-sm flex items-center flex-wrap gap-1.5">
                                        <span>{{ group.name }}</span>
                                        <span
                                            :class="group.is_required
                                                ? 'bg-red-500/15 text-red-500 border-red-500/30'
                                                : 'bg-slate-500/15 text-slate-400 border-slate-500/30'"
                                            class="text-[9px] uppercase px-2 py-0.5 rounded-full border font-bold"
                                        >
                                            {{ group.is_required ? 'Wymagane' : 'Opcjonalne' }}
                                        </span>
                                        <span class="text-[9px] uppercase px-2 py-0.5 rounded-full bg-amber-500/10 text-amber-600 dark:text-amber-400 border border-amber-500/20 font-bold">
                                            {{ getAssignedProductIdsForGroup(group).length }} dań
                                        </span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 mt-0.5">
                                        {{ group.selection_type === 'single' ? 'Wybór pojedynczy' : 'Wybór wielokrotny' }} • {{ (group.options || []).length }} opcji
                                    </p>
                                </div>

                                <div class="flex items-center gap-1 shrink-0">
                                    <button
                                        type="button"
                                        @click="startEditGroup(group)"
                                        class="p-1.5 rounded-lg bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:text-amber-500 cursor-pointer"
                                        title="Edytuj i przypisz produkty"
                                    >
                                        <Edit3 class="w-3.5 h-3.5" />
                                    </button>
                                    <button
                                        type="button"
                                        @click="deleteGroup(group)"
                                        class="p-1.5 rounded-lg bg-slate-200 dark:bg-slate-800 text-slate-700 dark:text-slate-300 hover:text-red-500 cursor-pointer"
                                        title="Usuń"
                                    >
                                        <Trash2 class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            </div>

                            <div class="flex flex-wrap gap-1.5 pt-1">
                                <span
                                    v-for="opt in (group.options || [])"
                                    :key="opt.id"
                                    class="text-[10px] px-2 py-0.5 rounded-lg bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 text-slate-700 dark:text-slate-300 font-medium inline-flex items-center gap-1"
                                >
                                    <Check class="w-2.5 h-2.5 text-amber-500" />
                                    <span>{{ opt.name }}</span>
                                    <span v-if="parseFloat(opt.price_modifier || 0) > 0" class="font-mono text-amber-500 font-bold">
                                        +{{ parseFloat(opt.price_modifier).toFixed(2) }}zł
                                    </span>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>

            </div>
        </div>
    </div>
</template>