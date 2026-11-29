<script setup>
import { computed } from 'vue';
import { Truck, Store, Phone, MapPin, AlertTriangle, ArrowLeft, ArrowRight } from 'lucide-vue-next';

const props = defineProps({
    form: { type: Object, required: true },
    minOrderWarning: { type: String, default: null },
    themeMode: { type: String, default: 'dark' }
});

defineEmits(['go-to-step1', 'go-to-step3']);

const isLight = computed(() => props.themeMode === 'light');
</script>

<template>
    <div class="space-y-4">
        <!-- WYBÓR SPOSOBU ODBIORU -->
        <div>
            <label :class="isLight ? 'text-slate-500' : 'text-slate-400'" class="block text-[10px] font-bold uppercase mb-1.5">
                Sposób realizacji:
            </label>
            <div class="grid grid-cols-2 gap-2">
                <button
                    type="button"
                    @click="form.type = 'dostawa'"
                    :class="form.type === 'dostawa'
                        ? (isLight ? 'bg-amber-50 text-amber-700 border-amber-500 font-bold' : 'bg-amber-500/20 text-amber-400 border-amber-500 font-bold')
                        : (isLight ? 'bg-slate-50 text-slate-600 border-slate-200 hover:border-slate-300' : 'bg-[#0B0F19] text-slate-400 border-slate-800 hover:border-slate-700')"
                    class="py-2.5 px-3 rounded-xl text-xs border flex items-center justify-center space-x-1.5 transition cursor-pointer"
                >
                    <Truck class="w-4 h-4" />
                    <span>Dostawa</span>
                </button>

                <button
                    type="button"
                    @click="form.type = 'wynos'"
                    :class="form.type === 'wynos'
                        ? (isLight ? 'bg-amber-50 text-amber-700 border-amber-500 font-bold' : 'bg-amber-500/20 text-amber-400 border-amber-500 font-bold')
                        : (isLight ? 'bg-slate-50 text-slate-600 border-slate-200 hover:border-slate-300' : 'bg-[#0B0F19] text-slate-400 border-slate-800 hover:border-slate-700')"
                    class="py-2.5 px-3 rounded-xl text-xs border flex items-center justify-center space-x-1.5 transition cursor-pointer"
                >
                    <Store class="w-4 h-4" />
                    <span>Odbiór osobisty</span>
                </button>
            </div>
        </div>

        <!-- NUMER TELEFONU -->
        <div>
            <label :class="isLight ? 'text-slate-500' : 'text-slate-400'" class="block text-[10px] font-bold uppercase mb-1">
                Telefon kontaktowy *
            </label>
            <div class="relative">
                <Phone class="w-3.5 h-3.5 text-amber-500 absolute left-3 top-1/2 -translate-y-1/2" />
                <input
                    v-model="form.phone"
                    type="tel"
                    placeholder="np. 500 600 700"
                    :class="isLight
                        ? 'bg-slate-50 border-slate-200 text-slate-900 placeholder-slate-400 focus:border-amber-500'
                        : 'bg-[#0B0F19] border-slate-800 text-white placeholder-slate-600 focus:border-amber-500'"
                    class="w-full border rounded-xl pl-9 pr-3 py-2.5 text-xs focus:outline-none transition"
                />
            </div>
        </div>

        <!-- ADRES DOSTAWY -->
        <div v-if="form.type === 'dostawa'">
            <label :class="isLight ? 'text-slate-500' : 'text-slate-400'" class="block text-[10px] font-bold uppercase mb-1">
                Adres dostawy (Ulica, numer domu/mieszkania) *
            </label>
            <div class="relative">
                <MapPin class="w-3.5 h-3.5 text-amber-500 absolute left-3 top-3" />
                <textarea
                    v-model="form.delivery_address"
                    rows="2"
                    placeholder="np. ul. Słoneczna 12/4"
                    :class="isLight
                        ? 'bg-slate-50 border-slate-200 text-slate-900 placeholder-slate-400 focus:border-amber-500'
                        : 'bg-[#0B0F19] border-slate-800 text-white placeholder-slate-600 focus:border-amber-500'"
                    class="w-full border rounded-xl pl-9 pr-3 py-2 text-xs focus:outline-none transition"
                ></textarea>
            </div>
        </div>

        <!-- OSTRZEŻENIE O MINIMALNEJ KWOCIE W DOSTAWIE -->
        <div
            v-if="minOrderWarning"
            :class="isLight
                ? 'bg-amber-50 border-amber-300 text-amber-800'
                : 'bg-amber-500/10 border-amber-500/30 text-amber-300'"
            class="p-3 rounded-xl border text-[11px] leading-relaxed flex items-start space-x-2"
        >
            <AlertTriangle class="w-4 h-4 text-amber-500 shrink-0 mt-0.5" />
            <span>{{ minOrderWarning }}</span>
        </div>

        <!-- PRZYCISKI NAWIGACJI -->
        <div class="flex space-x-2 pt-2">
            <button
                type="button"
                @click="$emit('go-to-step1')"
                :class="isLight
                    ? 'bg-slate-100 hover:bg-slate-200 text-slate-700'
                    : 'bg-slate-800 hover:bg-slate-700 text-slate-300'"
                class="w-1/3 font-bold py-3.5 rounded-xl text-xs uppercase cursor-pointer flex items-center justify-center space-x-1 transition"
            >
                <ArrowLeft class="w-4 h-4" />
                <span>Wstecz</span>
            </button>

            <button
                type="button"
                @click="$emit('go-to-step3')"
                :disabled="!form.phone || (form.type === 'dostawa' && (!form.delivery_address || minOrderWarning))"
                :class="isLight
                    ? 'disabled:bg-slate-200 disabled:text-slate-400'
                    : 'disabled:bg-slate-800 disabled:text-slate-600'"
                class="w-2/3 bg-red-600 hover:bg-red-700 text-white font-bold py-3.5 rounded-xl text-xs uppercase cursor-pointer flex items-center justify-center space-x-2 shadow-lg transition"
            >
                <span>Dalej: Płatność</span>
                <ArrowRight class="w-4 h-4" />
            </button>
        </div>
    </div>
</template>