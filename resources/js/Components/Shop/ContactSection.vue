<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { MapPin, Phone, Clock, Mail } from 'lucide-vue-next';

const props = defineProps({
    location: { type: Object, default: null },
    cmsSettings: { type: Object, default: () => ({}) },
    brandName: { type: String, default: 'Nasz Lokal' },
    themeMode: { type: String, default: 'dark' }
});

const page = usePage();
const isLight = computed(() => props.themeMode === 'light');

const displayAddress = computed(() => {
    return props.location?.address || page.props.restaurant?.address || '';
});

const displayPhone = computed(() => {
    return props.location?.phone || props.cmsSettings?.contact_phone || page.props.restaurant?.phone || '';
});

const displayEmail = computed(() => {
    return props.cmsSettings?.contact_email || page.props.restaurant?.email || '';
});

const mapUrl = computed(() => {
    if (props.cmsSettings?.map_embed_url) {
        return props.cmsSettings.map_embed_url;
    }
    if (displayAddress.value) {
        return `https://maps.google.com/maps?q=${encodeURIComponent(displayAddress.value)}&t=&z=15&ie=UTF8&iwloc=&output=embed`;
    }
    return null;
});
</script>

<template>
    <section id="kontakt" class="py-16 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 scroll-mt-20">
        <div :class="[
            isLight ? 'bg-white border-slate-200 text-slate-800 shadow-xl' : 'bg-slate-900 border-slate-800 text-white shadow-2xl',
            'rounded-3xl overflow-hidden border grid transition-colors',
            mapUrl ? 'md:grid-cols-2' : 'grid-cols-1 max-w-3xl mx-auto'
        ]">
            <div class="p-8 md:p-12 space-y-8 flex flex-col justify-center">
                <div class="space-y-3">
                    <span class="text-amber-500 font-semibold tracking-wider uppercase text-sm">
                        {{ cmsSettings?.contact_title || 'Odwiedź nas lub zadzwoń' }}
                    </span>
                    <h2 :class="isLight ? 'text-slate-900' : 'text-white'" class="text-3xl font-bold">
                        {{ location?.name || brandName }}
                    </h2>
                    <p v-if="cmsSettings?.contact_subtitle" :class="isLight ? 'text-slate-600' : 'text-slate-400'" class="text-sm">
                        {{ cmsSettings.contact_subtitle }}
                    </p>
                </div>

                <div :class="isLight ? 'text-slate-600' : 'text-slate-300'" class="space-y-4 font-light">
                    <div v-if="displayAddress" class="flex items-start space-x-3">
                        <MapPin class="w-5 h-5 text-amber-500 mt-1 shrink-0" />
                        <div>
                            <strong :class="isLight ? 'text-slate-900' : 'text-white'" class="font-semibold block">Adres lokalu:</strong>
                            <span>{{ displayAddress }}</span>
                        </div>
                    </div>

                    <div v-if="displayPhone" class="flex items-center space-x-3">
                        <Phone class="w-5 h-5 text-amber-500 shrink-0" />
                        <div>
                            <strong :class="isLight ? 'text-slate-900' : 'text-white'" class="font-semibold">Telefon: </strong>
                            <a :href="'tel:' + displayPhone" class="hover:text-amber-500 transition text-amber-500 font-medium">
                                {{ displayPhone }}
                            </a>
                        </div>
                    </div>

                    <div v-if="displayEmail" class="flex items-center space-x-3">
                        <Mail class="w-5 h-5 text-amber-500 shrink-0" />
                        <div>
                            <strong :class="isLight ? 'text-slate-900' : 'text-white'" class="font-semibold">E-mail: </strong>
                            <a :href="'mailto:' + displayEmail" class="hover:text-amber-500 transition text-amber-500 font-medium">
                                {{ displayEmail }}
                            </a>
                        </div>
                    </div>

                    <div v-if="cmsSettings?.opening_hours" class="flex items-start space-x-3">
                        <Clock class="w-5 h-5 text-amber-500 mt-1 shrink-0" />
                        <div>
                            <strong :class="isLight ? 'text-slate-900' : 'text-white'" class="font-semibold block">Godziny otwarcia:</strong>
                            <div class="whitespace-pre-line text-sm mt-0.5">{{ cmsSettings.opening_hours }}</div>
                        </div>
                    </div>
                </div>
            </div>
            
            <div v-if="mapUrl" class="h-96 md:h-auto bg-[#0B0F19] relative border-t md:border-t-0 md:border-l border-slate-800 overflow-hidden">
                <iframe :src="mapUrl" class="w-full h-full border-0" loading="lazy" referrerpolicy="no-referrer-when-downgrade"></iframe>
            </div>
        </div>
    </section>
</template>