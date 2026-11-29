<script setup>
import { useForm } from '@inertiajs/vue3';
import { Image, Trash2, Save, ShieldCheck, Phone, FileText } from 'lucide-vue-next';

const props = defineProps({
    cmsSettings: {
        type: Object,
        default: () => ({})
    }
});

const form = useForm({
    restaurant_name:   props.cmsSettings?.restaurant_name || '',
    hero_badge:        props.cmsSettings?.hero_badge || '',
    hero_title:        props.cmsSettings?.hero_title || '',
    hero_subtitle:     props.cmsSettings?.hero_subtitle || '',
    about_title:       props.cmsSettings?.about_title || '',
    about_text:        props.cmsSettings?.about_text || '',
    contact_title:     props.cmsSettings?.contact_title || '',
    contact_subtitle:  props.cmsSettings?.contact_subtitle || '',
    opening_hours:     props.cmsSettings?.opening_hours || '',
    restaurant_phone:  props.cmsSettings?.contact_phone || '',
    restaurant_email:  props.cmsSettings?.contact_email || '',
    cms_map_embed_url: props.cmsSettings?.map_embed_url || '',
    privacy_policy:    props.cmsSettings?.privacy_policy || '',
    logo:              null,
    hero_image:        null,
    remove_logo:       false,
    remove_hero_image: false,
});

const submit = () => {
    form.post(route('admin.store-appearance.cms'), {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            form.logo = null;
            form.hero_image = null;
            form.remove_logo = false;
            form.remove_hero_image = false;
        }
    });
};
</script>

<template>
    <form @submit.prevent="submit" class="space-y-6">
        
        <!-- SEKCJA 1: LOGO I ZDJĘCIE HERO -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-lg dark:shadow-xl space-y-5 transition-colors">
            <h3 class="text-sm font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wider flex items-center gap-2">
                <Image class="w-4 h-4 text-amber-500" />
                <span>Identyfikacja wizualna i baner Hero</span>
            </h3>

            <div class="grid md:grid-cols-2 gap-6">
                <!-- LOGO -->
                <div class="space-y-2">
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Logo lokalu (PNG/WEBP/SVG)</label>
                    <div v-if="cmsSettings?.logo_path && !form.remove_logo" class="flex items-center gap-3 bg-slate-50 dark:bg-[#0B0F19] p-3 rounded-xl border border-slate-200 dark:border-slate-800">
                        <img :src="cmsSettings.logo_path" alt="Logo" class="h-12 w-auto object-contain rounded" />
                        <button type="button" @click="form.remove_logo = true" class="text-xs text-red-600 dark:text-red-400 hover:text-red-500 flex items-center gap-1 cursor-pointer font-semibold">
                            <Trash2 class="w-3.5 h-3.5" /> Usuń logo
                        </button>
                    </div>
                    <input
                        type="file"
                        accept="image/*"
                        @change="e => form.logo = e.target.files[0]"
                        class="block w-full text-xs text-slate-500 dark:text-slate-400 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border file:border-slate-200 dark:file:border-slate-700 file:text-xs file:font-bold file:bg-slate-100 dark:file:bg-slate-800 file:text-slate-800 dark:file:text-white hover:file:bg-slate-200 dark:hover:file:bg-slate-700 cursor-pointer"
                    />
                </div>

                <!-- HERO IMAGE -->
                <div class="space-y-2">
                    <label class="block text-xs font-bold text-slate-600 dark:text-slate-300 uppercase">Zdjęcie główne w tle Hero (max 4MB)</label>
                    <div v-if="cmsSettings?.hero_image_path && !form.remove_hero_image" class="flex items-center gap-3 bg-slate-50 dark:bg-[#0B0F19] p-3 rounded-xl border border-slate-200 dark:border-slate-800">
                        <img :src="cmsSettings.hero_image_path" alt="Hero" class="h-12 w-20 object-cover rounded" />
                        <button type="button" @click="form.remove_hero_image = true" class="text-xs text-red-600 dark:text-red-400 hover:text-red-500 flex items-center gap-1 cursor-pointer font-semibold">
                            <Trash2 class="w-3.5 h-3.5" /> Usuń zdjęcie
                        </button>
                    </div>
                    <input
                        type="file"
                        accept="image/*"
                        @change="e => form.hero_image = e.target.files[0]"
                        class="block w-full text-xs text-slate-500 dark:text-slate-400 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border file:border-slate-200 dark:file:border-slate-700 file:text-xs file:font-bold file:bg-slate-100 dark:file:bg-slate-800 file:text-slate-800 dark:file:text-white hover:file:bg-slate-200 dark:hover:file:bg-slate-700 cursor-pointer"
                    />
                </div>
            </div>

            <div class="grid md:grid-cols-2 gap-4 pt-2">
                <div>
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase mb-1">Nazwa lokalu na stronie *</label>
                    <input
                        v-model="form.restaurant_name"
                        type="text"
                        required
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:border-amber-500 focus:ring-0 transition"
                    />
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase mb-1">Mały napis nad tytułem (Badge)</label>
                    <input
                        v-model="form.hero_badge"
                        type="text"
                        placeholder="np. Prawdziwa włoska pizza w Twoim mieście"
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-600 focus:border-amber-500 focus:ring-0 transition"
                    />
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase mb-1">Nagłówek główny (H1 w Hero)</label>
                <input
                    v-model="form.hero_title"
                    type="text"
                    class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:border-amber-500 focus:ring-0 transition"
                />
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase mb-1">Opis pod nagłówkiem (Hero Subtitle)</label>
                <textarea
                    v-model="form.hero_subtitle"
                    rows="2"
                    class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:border-amber-500 focus:ring-0 transition"
                ></textarea>
            </div>
        </div>

        <!-- SEKCJA 2: O NAS -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-lg dark:shadow-xl space-y-4 transition-colors">
            <h3 class="text-sm font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wider flex items-center gap-2">
                <FileText class="w-4 h-4 text-amber-500" />
                <span>Sekcja „O nas” (opcjonalna)</span>
            </h3>
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase mb-1">Nagłówek sekcji O nas</label>
                <input
                    v-model="form.about_title"
                    type="text"
                    placeholder="np. Poznaj naszą kuchnię"
                    class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-600 focus:border-amber-500 focus:ring-0 transition"
                />
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase mb-1">Treść opisu lokalu (zostaw puste, aby ukryć sekcję)</label>
                <textarea
                    v-model="form.about_text"
                    rows="3"
                    class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:border-amber-500 focus:ring-0 transition"
                ></textarea>
            </div>
        </div>

        <!-- SEKCJA 3: KONTAKT, GODZINY OTWARCIA I MAPA -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-lg dark:shadow-xl space-y-4 transition-colors">
            <h3 class="text-sm font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wider flex items-center gap-2">
                <Phone class="w-4 h-4 text-amber-500" />
                <span>Kontakt, godziny otwarcia i mapa</span>
            </h3>

            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase mb-1">Telefon kontaktowy</label>
                    <input
                        v-model="form.restaurant_phone"
                        type="text"
                        placeholder="+48 500 600 700"
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-600 focus:border-amber-500 focus:ring-0 transition"
                    />
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase mb-1">E-mail kontaktowy</label>
                    <input
                        v-model="form.restaurant_email"
                        type="email"
                        placeholder="kontakt@lokal.pl"
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-600 focus:border-amber-500 focus:ring-0 transition"
                    />
                </div>
            </div>

            <div class="grid md:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase mb-1">Godziny otwarcia</label>
                    <textarea
                        v-model="form.opening_hours"
                        rows="3"
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl px-3.5 py-2.5 text-sm text-slate-900 dark:text-white focus:border-amber-500 focus:ring-0 transition"
                    ></textarea>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-500 dark:text-slate-400 uppercase mb-1">Link lub kod iframe z Google Maps</label>
                    <textarea
                        v-model="form.cms_map_embed_url"
                        rows="3"
                        placeholder="Wklej link osadzania z Google Maps (opcjonalnie — domyślnie mapa generuje się z adresu lokalu)"
                        class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-600 font-mono focus:border-amber-500 focus:ring-0 transition"
                    ></textarea>
                </div>
            </div>
        </div>

        <!-- SEKCJA 4: POLITYKA PRYWATNOŚCI -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl p-6 shadow-lg dark:shadow-xl space-y-4 transition-colors">
            <h3 class="text-sm font-bold text-amber-600 dark:text-amber-400 uppercase tracking-wider flex items-center gap-2">
                <ShieldCheck class="w-4 h-4 text-amber-500" />
                <span>Polityka Prywatności i RODO</span>
            </h3>
            <p class="text-xs text-slate-500 dark:text-slate-400">
                Treść wyświetlana po kliknięciu „Polityka Prywatności” w stopce strony oraz w koszyku zamówienia. Jeśli zostawisz puste pole, wyświetli się domyślna klauzula RODO z danymi Twojego lokalu.
            </p>
            <textarea
                v-model="form.privacy_policy"
                rows="6"
                placeholder="Wpisz własną treść Polityki Prywatności..."
                class="w-full bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 rounded-xl px-3.5 py-2.5 text-xs text-slate-900 dark:text-white placeholder-slate-400 dark:placeholder-slate-600 leading-relaxed focus:border-amber-500 focus:ring-0 transition"
            ></textarea>
        </div>

        <div class="flex justify-end">
            <button
                type="submit"
                :disabled="form.processing"
                class="bg-amber-500 hover:bg-amber-600 text-slate-950 font-black px-6 py-3 rounded-xl text-xs uppercase tracking-wider transition flex items-center gap-2 shadow-lg shadow-amber-500/20 cursor-pointer"
            >
                <Save class="w-4 h-4" />
                <span>{{ form.processing ? 'Zapisywanie...' : 'Zapisz zmiany na stronie' }}</span>
            </button>
        </div>
    </form>
</template>