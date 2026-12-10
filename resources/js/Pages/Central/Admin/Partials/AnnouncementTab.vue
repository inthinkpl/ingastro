<script setup>
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { Megaphone, Info, CheckCircle2, AlertTriangle, ShieldAlert, ExternalLink, X } from 'lucide-vue-next';

const props = defineProps({
    announcement: Object,
});

const form = useForm({
    title: props.announcement?.title || '',
    message: props.announcement?.message || '',
    type: props.announcement?.type || 'info',
    link_text: props.announcement?.link_text || '',
    link_url: props.announcement?.link_url || '',
    is_active: Boolean(props.announcement?.is_active),
    is_dismissible: props.announcement?.is_dismissible !== undefined ? Boolean(props.announcement.is_dismissible) : true,
    expires_at: props.announcement?.expires_at || '',
});

const submit = () => {
    form.put(route('central.admin.announcement.update'), {
        preserveScroll: true,
    });
};

const bannerStyles = computed(() => {
    const map = {
        info: {
            wrapper: 'bg-indigo-950 border-indigo-500/40 text-indigo-100',
            badge: 'bg-indigo-500 text-white',
            icon: Info,
            label: 'Informacja',
        },
        success: {
            wrapper: 'bg-emerald-950 border-emerald-500/40 text-emerald-100',
            badge: 'bg-emerald-500 text-slate-950',
            icon: CheckCircle2,
            label: 'Nowość',
        },
        warning: {
            wrapper: 'bg-amber-950 border-amber-500/40 text-amber-100',
            badge: 'bg-amber-500 text-slate-950',
            icon: AlertTriangle,
            label: 'Ważne',
        },
        danger: {
            wrapper: 'bg-red-950 border-red-500/50 text-red-100',
            badge: 'bg-red-600 text-white',
            icon: ShieldAlert,
            label: 'Alert / Przerwa',
        },
    };
    return map[form.type] || map.info;
});
</script>

<template>
    <div class="space-y-6 pt-4">
        <!-- PODGLĄD NA ŻYWO -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-black uppercase tracking-wider text-slate-500">
                    Podgląd paska w panelu każdego lokalu
                </span>
                <span
                    :class="form.is_active ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600'"
                    class="px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase"
                >
                    {{ form.is_active ? 'Widoczny dla lokali' : 'Ukryty (szkic)' }}
                </span>
            </div>

            <div
                :class="bannerStyles.wrapper"
                class="rounded-xl border px-4 py-3 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 text-xs shadow-md"
            >
                <div class="flex items-start sm:items-center space-x-3">
                    <span :class="bannerStyles.badge" class="px-2 py-0.5 rounded text-[10px] font-black uppercase tracking-wider shrink-0 flex items-center gap-1">
                        <component :is="bannerStyles.icon" class="w-3 h-3" />
                        <span>{{ bannerStyles.label }}</span>
                    </span>
                    <div>
                        <strong class="font-bold text-white mr-1.5">{{ form.title || 'Tytuł komunikatu systemowego' }}:</strong>
                        <span>{{ form.message || 'Tutaj pojawi się treść wiadomości wyświetlanej na górze ekranu w restauracjach.' }}</span>
                    </div>
                </div>

                <div class="flex items-center space-x-3 shrink-0 self-end sm:self-center">
                    <span
                        v-if="form.link_text"
                        class="underline font-bold text-white inline-flex items-center gap-1"
                    >
                        <span>{{ form.link_text }}</span>
                        <ExternalLink class="w-3 h-3" />
                    </span>
                    <span v-if="form.is_dismissible" class="p-1 rounded bg-white/10 text-white/70">
                        <X class="w-3.5 h-3.5" />
                    </span>
                </div>
            </div>
        </div>

        <!-- FORMULARZ EDYCJI -->
        <form @submit.prevent="submit" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-5">
            <div class="flex items-center space-x-2 border-b border-slate-100 pb-3">
                <Megaphone class="w-5 h-5 text-amber-500" />
                <h3 class="font-black text-base text-slate-900">Konfiguracja Komunikatu Globalnego (Broadcast)</h3>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div class="md:col-span-2">
                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Nagłówek komunikatu</label>
                    <input
                        type="text"
                        v-model="form.title"
                        required
                        placeholder="np. Nowa integracja Pyszne.pl już dostępna!"
                        class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                    />
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Typ / Kolor paska</label>
                    <select v-model="form.type" class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500">
                        <option value="info">Informacja (Indygo)</option>
                        <option value="success">Nowa funkcja (Zielony)</option>
                        <option value="warning">Ważne ogłoszenie (Bursztynowy)</option>
                        <option value="danger">Przerwa techniczna / Pilne (Czerwony)</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Treść wiadomości</label>
                <textarea
                    v-model="form.message"
                    rows="3"
                    required
                    placeholder="np. W nocy z niedzieli na poniedziałek (02:00 - 02:30) przeprowadzimy aktualizację serwerów..."
                    class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                ></textarea>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Tekst przycisku / linku (opcjonalnie)</label>
                    <input
                        type="text"
                        v-model="form.link_text"
                        placeholder="np. Zobacz instrukcję"
                        class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                    />
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Adres URL (opcjonalnie)</label>
                    <input
                        type="url"
                        v-model="form.link_url"
                        placeholder="https://ingastro.pl/aktualnosci"
                        class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                    />
                </div>

                <div>
                    <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Auto-wygaśnięcie (opcjonalnie)</label>
                    <input
                        type="datetime-local"
                        v-model="form.expires_at"
                        class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                    />
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pt-3 border-t border-slate-100">
                <div class="flex flex-wrap items-center gap-6">
                    <label class="flex items-center space-x-2.5 cursor-pointer">
                        <input type="checkbox" v-model="form.is_active" class="w-4 h-4 text-amber-500 border-slate-300 rounded focus:ring-amber-500">
                        <span class="text-sm font-bold text-slate-900">Publikuj pasek w panelach lokali</span>
                    </label>

                    <label class="flex items-center space-x-2.5 cursor-pointer">
                        <input type="checkbox" v-model="form.is_dismissible" class="w-4 h-4 text-amber-500 border-slate-300 rounded focus:ring-amber-500">
                        <span class="text-sm font-medium text-slate-700">Pozwól pracownikom zamknąć komunikat (X)</span>
                    </label>
                </div>

                <button
                    type="submit"
                    :disabled="form.processing"
                    class="px-6 py-2.5 bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs uppercase tracking-wider rounded-xl transition shadow-lg shadow-amber-500/20 cursor-pointer shrink-0"
                >
                    Zapisz Komunikat Globalny
                </button>
            </div>
        </form>
    </div>
</template>