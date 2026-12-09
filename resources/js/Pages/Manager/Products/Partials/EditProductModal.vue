<script setup>
import { ref, watch } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import { Edit3, X, Upload, Trash2, Wand2, Plus, ListChecks, Layers } from 'lucide-vue-next';

const props = defineProps({
    isOpen: Boolean,
    product: Object,
    categories: Array,
    optionGroups: { type: Array, default: () => [] }
});

const emit = defineEmits(['close']);

const isCustomCategory = ref(false);

const VARIANT_PRESETS = {
    'Pizza': [
        { size_name: 'Mała (32cm)', weight: '420g', price: 28.00 },
        { size_name: 'Duża (42cm)', weight: '680g', price: 38.00 }
    ],
    'Kebab': [
        { size_name: 'Mały', weight: '350g', price: 22.00 },
        { size_name: 'Duży', weight: '500g', price: 28.00 }
    ],
    'Burgery': [
        { size_name: 'Pojedynczy', weight: '340g', price: 29.00 },
        { size_name: 'Podwójny', weight: '500g', price: 39.00 }
    ],
    'Makarony': [
        { size_name: 'Porcja Standard', weight: '350g', price: 32.00 },
        { size_name: 'Porcja Powiększona', weight: '500g', price: 42.00 }
    ],
    'Pasta': [
        { size_name: 'Porcja Standard', weight: '350g', price: 32.00 },
        { size_name: 'Porcja Powiększona', weight: '500g', price: 42.00 }
    ],
    'Sałatki': [
        { size_name: 'Porcja Standard', weight: '300g', price: 24.00 },
        { size_name: 'Porcja Maxi', weight: '500g', price: 32.00 }
    ],
    'Burger': [
        { size_name: 'Pojedynczy', weight: '340g', price: 29.00 },
        { size_name: 'Podwójny', weight: '500g', price: 39.00 }
    ],
    'Napoje': [
        { size_name: 'Puszka', weight: '0.33l', price: 7.00 },
        { size_name: 'Butelka', weight: '0.5l', price: 9.00 },
        { size_name: 'Butelka duża', weight: '1l', price: 14.00 }
    ],
    'Desery': [
        { size_name: 'Porcja Standard', weight: '180g', price: 18.00 }
    ],
    'Sosy': [
        { size_name: 'Pojemnik', weight: '50ml', price: 4.00 }
    ],
    'Frytki': [
        { size_name: 'Małe', weight: '150g', price: 10.00 },
        { size_name: 'Duże', weight: '250g', price: 15.00 }
    ]
};

const editForm = useForm({
    _method: 'PUT',
    name: '',
    category: '',
    vat_rate: 8,
    description: '',
    allergens: '',
    image: null,
    is_active: true,
    show_bom_ingredients: false,
    option_group_ids: [],
    variants: []
});

const toggleOptionGroup = (groupId) => {
    const id = Number(groupId);
    const idx = editForm.option_group_ids.indexOf(id);
    if (idx === -1) {
        editForm.option_group_ids.push(id);
    } else {
        editForm.option_group_ids.splice(idx, 1);
    }
};

const hydrateFormFromProduct = (prod) => {
    if (!prod) return;
    editForm.clearErrors();
    editForm.name = prod.name || '';
    editForm.category = prod.category || '';
    editForm.vat_rate = Number(prod.vat_rate ?? 8);
    editForm.description = prod.description || '';
    editForm.allergens = prod.allergens || '';
    editForm.is_active = Boolean(prod.is_active);
    editForm.show_bom_ingredients = Boolean(prod.show_bom_ingredients);
    editForm.image = null;

    const existingGroups = prod.option_groups || prod.active_option_groups || [];
    editForm.option_group_ids = existingGroups.map(g => Number(g.id));

    if (prod.variants && prod.variants.length > 0) {
        editForm.variants = prod.variants.map(v => ({
            id: v.id,
            size_name: v.size_name,
            weight: v.weight || '',
            price: parseFloat(v.price)
        }));
    } else {
        editForm.variants = [{ size_name: 'Porcja Standard', weight: '', price: 0.00 }];
    }

    if (props.categories && props.categories.length > 0) {
        isCustomCategory.value = !props.categories.includes(prod.category);
    } else {
        isCustomCategory.value = true;
    }
};

watch(() => [props.product, props.isOpen], ([newProduct, opened]) => {
    if (opened && newProduct) {
        hydrateFormFromProduct(newProduct);
    }
}, { immediate: true, deep: true });

const toggleCategoryMode = () => {
    isCustomCategory.value = !isCustomCategory.value;
    if (isCustomCategory.value) {
        editForm.category = '';
    } else if (props.categories && props.categories.length > 0) {
        editForm.category = props.categories[0];
    }
};

const applyPreset = () => {
    const preset = VARIANT_PRESETS[editForm.category];
    if (preset) {
        editForm.variants = preset.map(v => ({
            size_name: v.size_name,
            weight: v.weight || '',
            price: v.price
        }));
    } else {
        editForm.variants = [{ size_name: 'Porcja Standard', weight: '', price: 0.00 }];
    }
};

const addVariantRow = () => {
    editForm.variants.push({ size_name: '', weight: '', price: 0.00 });
};

const removeVariantRow = (index) => {
    const variantToRemove = editForm.variants[index];

    if (editForm.variants.length <= 1) {
        alert('Produkt musi posiadać przynajmniej jeden wariant cenowy!');
        return;
    }

    if (variantToRemove && variantToRemove.id) {
        if (confirm(`Czy na pewno chcesz usunąć wariant "${variantToRemove.size_name}"?`)) {
            router.delete(route('manager.products.variants.destroy', variantToRemove.id), {
                preserveScroll: true,
                onSuccess: () => {
                    editForm.variants.splice(index, 1);
                }
            });
        }
    } else {
        editForm.variants.splice(index, 1);
    }
};

const handleClose = () => {
    emit('close');
};

const submitEdit = () => {
    if (!props.product) return;

    editForm
        .transform((data) => ({
            ...data,
            variants: JSON.stringify(data.variants),
            option_group_ids: JSON.stringify(data.option_group_ids || []),
        }))
        .post(route('manager.products.update', props.product.id), {
            preserveScroll: true,
            forceFormData: true,
            onSuccess: () => {
                editForm.image = null;
                emit('close');
            },
            onError: (errors) => {
                console.error('Błędy aktualizacji produktu/zdjęcia:', errors);
            }
        });
};
</script>

<template>
    <div v-if="isOpen && product" class="fixed inset-0 bg-slate-900/60 dark:bg-black/80 backdrop-blur-sm flex items-center justify-center p-4 z-50">
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 w-full max-w-xl shadow-2xl space-y-4 max-h-[90vh] overflow-y-auto transition-colors duration-200">
            
            <!-- HEADER MODALA -->
            <div class="border-b border-slate-100 dark:border-slate-800 pb-3 flex justify-between items-center sticky top-0 bg-white dark:bg-slate-900 z-10">
                <h3 class="text-xs font-bold text-amber-600 dark:text-amber-500 uppercase tracking-widest flex items-center space-x-2">
                    <Edit3 class="w-4 h-4" />
                    <span>Edycja Pozycji: {{ product.name }}</span>
                </h3>
                <button type="button" @click="handleClose" class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-1 cursor-pointer transition">
                    <X class="w-5 h-5" />
                </button>
            </div>
            
            <form @submit.prevent="submitEdit" class="space-y-4 text-xs">
                <!-- NAZWA POTRAWY -->
                <div>
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">Nazwa potrawy</label>
                    <input 
                        v-model="editForm.name" 
                        type="text" 
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-medium focus:border-red-500 focus:outline-none transition" 
                        required 
                    />
                    <span v-if="editForm.errors.name" class="text-red-500 dark:text-red-400 block mt-1">{{ editForm.errors.name }}</span>
                </div>

                <!-- KATEGORIA I STAWKA VAT -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <div class="flex justify-between items-center mb-1">
                            <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase">Kategoria</label>
                            <button 
                                type="button" 
                                @click="toggleCategoryMode" 
                                class="text-[11px] text-amber-600 dark:text-amber-500 hover:text-amber-500 dark:hover:text-amber-400 font-bold uppercase transition cursor-pointer"
                            >
                                {{ isCustomCategory ? '← Lista' : '+ Nowa' }}
                            </button>
                        </div>

                        <select 
                            v-if="!isCustomCategory" 
                            v-model="editForm.category" 
                            class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-medium focus:border-red-500 focus:outline-none cursor-pointer transition" 
                            required
                        >
                            <option v-for="cat in categories" :key="cat" :value="cat" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">
                                {{ cat }}
                            </option>
                        </select>

                        <input 
                            v-else 
                            v-model="editForm.category" 
                            type="text" 
                            placeholder="np. Makarony, Desery..." 
                            class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white placeholder-slate-400 font-medium focus:border-red-500 focus:outline-none transition" 
                            required 
                        />
                    </div>

                    <div>
                        <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">Stawka VAT (PTU)</label>
                        <select
                            v-model="editForm.vat_rate"
                            class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white font-medium focus:border-red-500 focus:outline-none cursor-pointer transition"
                        >
                            <option :value="8">8% VAT — Gastronomia (PTU B)</option>
                            <option :value="23">23% VAT — Napoje / Inne (PTU A)</option>
                            <option :value="5">5% VAT — Wypieki / Podst. (PTU C)</option>
                            <option :value="0">0% VAT — Zerowa (PTU D)</option>
                        </select>
                        <span v-if="editForm.errors.vat_rate" class="text-red-500 dark:text-red-400 block mt-1">{{ editForm.errors.vat_rate }}</span>
                    </div>
                </div>

                <!-- WARIANTY ROZMIARÓW, GRAMATURY I CEN -->
                <div class="space-y-2 border-t border-b border-slate-100 dark:border-slate-800 py-3">
                    <div class="flex justify-between items-center">
                        <label class="block font-bold text-amber-600 dark:text-amber-500 uppercase">Warianty, Gramatura i Ceny</label>
                        <button 
                            type="button" 
                            @click="applyPreset" 
                            class="text-[10px] text-slate-500 dark:text-slate-400 hover:text-amber-600 dark:hover:text-amber-400 font-bold uppercase flex items-center space-x-1 cursor-pointer transition"
                        >
                            <Wand2 class="w-3 h-3 text-amber-500" />
                            <span>Przywróć presety dla: {{ editForm.category || 'Kategorii' }}</span>
                        </button>
                    </div>

                    <div class="space-y-2">
                        <div v-for="(v, idx) in editForm.variants" :key="v.id || idx" class="flex items-center space-x-2 bg-slate-50 dark:bg-[#0B0F19] p-2 rounded-xl border border-slate-200 dark:border-slate-800">
                            <input 
                                v-model="v.size_name" 
                                type="text" 
                                placeholder="Wariant (np. Mała 32cm)" 
                                class="w-5/12 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-lg p-2 text-xs text-slate-900 dark:text-white placeholder-slate-400 focus:outline-none" 
                                required 
                            />

                            <input 
                                v-model="v.weight" 
                                type="text" 
                                placeholder="Gramatura (np. 420g)" 
                                class="w-4/12 bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-lg p-2 text-xs text-slate-700 dark:text-slate-300 placeholder-slate-400 focus:outline-none" 
                            />
                            
                            <div class="w-3/12 relative">
                                <input 
                                    v-model.number="v.price" 
                                    type="number" 
                                    step="0.01" 
                                    placeholder="Cena" 
                                    class="w-full bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-lg p-2 text-xs text-amber-600 dark:text-amber-400 font-mono font-bold pr-5 text-right focus:outline-none" 
                                    required 
                                />
                                <span class="absolute right-1.5 top-2 text-[10px] text-slate-400 dark:text-slate-500 font-bold">zł</span>
                            </div>

                            <button 
                                type="button" 
                                @click="removeVariantRow(idx)" 
                                :disabled="editForm.variants.length === 1"
                                class="text-slate-400 hover:text-red-500 dark:hover:text-red-400 disabled:opacity-20 p-1 cursor-pointer transition shrink-0"
                                title="Usuń ten wariant"
                            >
                                <Trash2 class="w-4 h-4" />
                            </button>
                        </div>
                    </div>

                    <button 
                        type="button" 
                        @click="addVariantRow" 
                        class="w-full border border-dashed border-slate-300 dark:border-slate-800 hover:border-slate-400 dark:hover:border-slate-700 text-slate-600 dark:text-slate-400 py-2 rounded-xl text-xs font-bold uppercase transition flex items-center justify-center space-x-1 cursor-pointer"
                    >
                        <Plus class="w-3.5 h-3.5 text-amber-500" />
                        <span>Dodaj nowy wariant / rozmiar</span>
                    </button>
                </div>

                <!-- GRUPY OPCJI WYBORU (NP. MIĘSO, SOSY) -->
                <div v-if="optionGroups.length > 0" class="space-y-2 border-b border-slate-100 dark:border-slate-800 pb-3">
                    <label class="block font-bold text-amber-600 dark:text-amber-500 uppercase flex items-center gap-1.5">
                        <ListChecks class="w-3.5 h-3.5" />
                        <span>Wymagane i opcjonalne grupy wyboru przy zamówieniu</span>
                    </label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        <label
                            v-for="group in optionGroups"
                            :key="group.id"
                            :class="editForm.option_group_ids.includes(Number(group.id))
                                ? 'bg-amber-500/15 border-amber-500 text-slate-900 dark:text-white'
                                : 'bg-slate-50 dark:bg-[#0B0F19] border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-400'"
                            class="p-2.5 rounded-xl border flex items-center justify-between gap-2 cursor-pointer transition"
                        >
                            <div class="flex items-center gap-2 min-w-0">
                                <input
                                    type="checkbox"
                                    :checked="editForm.option_group_ids.includes(Number(group.id))"
                                    @change="toggleOptionGroup(group.id)"
                                    class="rounded border-slate-300 dark:border-slate-700 text-amber-500 focus:ring-0 h-4 w-4 cursor-pointer"
                                />
                                <span class="font-bold truncate">{{ group.name }}</span>
                            </div>
                            <span
                                :class="group.is_required ? 'text-red-500' : 'text-slate-400'"
                                class="text-[9px] uppercase font-black shrink-0"
                            >
                                {{ group.is_required ? 'Wymagane' : 'Opcja' }}
                            </span>
                        </label>
                    </div>
                </div>

                <!-- PERSONALIZACJA SKŁADNIKÓW BOM PRZY ZAMAWIANIU -->
                <label class="flex items-start gap-3 p-3 rounded-2xl border border-slate-200 dark:border-slate-800 bg-slate-50 dark:bg-[#0B0F19] cursor-pointer hover:border-amber-500/50 transition">
                    <input
                        v-model="editForm.show_bom_ingredients"
                        type="checkbox"
                        class="mt-0.5 rounded border-slate-300 dark:border-slate-700 text-amber-500 focus:ring-0 h-4 w-4 cursor-pointer"
                    />
                    <div class="space-y-0.5">
                        <span class="font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                            <Layers class="w-3.5 h-3.5 text-emerald-500 shrink-0" />
                            <span>Pokaż składniki z receptury BOM przy zamawianiu</span>
                        </span>
                        <span class="text-[11px] text-slate-500 dark:text-slate-400 leading-snug block">
                            Zaznacz dla dań komponowanych (np. pizza, burger, kebab). Klient w sklepie oraz kelner na kasie POS będą mogli usunąć składnik („Bez”) lub dodać porcję „+ Extra”. Pozostaw odznaczone dla napojów i gotowych produktów.
                        </span>
                    </div>
                </label>

                <!-- OPIS DANIA -->
                <div>
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">Opis dania</label>
                    <textarea v-model="editForm.description" rows="2" placeholder="Składniki, opis na stronę..." class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white placeholder-slate-400 font-medium focus:border-red-500 focus:outline-none transition"></textarea>
                </div>

                <!-- ALERGENY (UE 1169/2011) -->
                <div>
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1">Alergeny (Rozporządzenie UE 1169/2011)</label>
                    <input 
                        v-model="editForm.allergens" 
                        type="text" 
                        placeholder="np. gluten, mleko (laktoza), jaja, seler, orzechy" 
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2.5 text-slate-900 dark:text-white placeholder-slate-400 font-medium focus:border-red-500 focus:outline-none transition" 
                    />
                    <span v-if="editForm.errors.allergens" class="text-red-500 dark:text-red-400 block mt-1">{{ editForm.errors.allergens }}</span>
                </div>

                <!-- ZDJĘCIE -->
                <div>
                    <label class="block font-bold text-slate-600 dark:text-slate-400 uppercase mb-1 flex items-center space-x-1">
                        <Upload class="w-3.5 h-3.5 text-amber-500" />
                        <span>Zmień zdjęcie potrawy (opcjonalnie)</span>
                    </label>
                    <input 
                        type="file" 
                        @change="e => editForm.image = e.target.files[0]" 
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl p-2 text-slate-900 dark:text-white font-medium focus:border-red-500 transition" 
                        accept="image/*" 
                    />
                    <span v-if="editForm.errors.image" class="text-red-500 dark:text-red-400 block mt-1">{{ editForm.errors.image }}</span>
                </div>

                <!-- AKTYWNY -->
                <div class="flex items-center space-x-2 py-1">
                    <input type="checkbox" v-model="editForm.is_active" id="edit_active" class="rounded border-slate-300 dark:border-slate-800 bg-slate-50 dark:bg-[#0B0F19] text-red-600 focus:ring-0 h-4 w-4 cursor-pointer" />
                    <label for="edit_active" class="font-bold text-slate-700 dark:text-slate-300 uppercase select-none cursor-pointer">Pozycja aktywna w menu</label>
                </div>

                <!-- PRZYCISKI -->
                <div class="flex space-x-3 pt-3 border-t border-slate-100 dark:border-slate-800">
                    <button type="button" @click="handleClose" class="w-1/3 bg-slate-100 dark:bg-[#0B0F19] hover:bg-slate-200 dark:hover:bg-slate-800 border border-slate-200 dark:border-slate-800 text-slate-600 dark:text-slate-400 py-3 rounded-xl font-bold uppercase transition cursor-pointer">
                        Anuluj
                    </button>
                    <button type="submit" :disabled="editForm.processing" class="w-2/3 bg-gradient-to-r from-red-600 to-amber-500 hover:from-red-700 hover:to-amber-600 font-bold text-white py-3 rounded-xl uppercase tracking-wider transition shadow-lg cursor-pointer disabled:opacity-50">
                        {{ editForm.processing ? 'Zapisywanie...' : 'Zapisz Zmiany' }}
                    </button>
                </div>
            </form>

        </div>
    </div>
</template>