<script setup>
import { ref } from 'vue';
import { router, Link } from '@inertiajs/vue3';
import { Pencil } from 'lucide-vue-next';

const props = defineProps({
    shifts: Object,
    users: Array,
    filters: Object
});

const emit = defineEmits(['edit-shift']);

const filterForm = ref({
    user_id: props.filters?.user_id || 'all',
    date_from: props.filters?.date_from || '',
    date_to: props.filters?.date_to || ''
});

const applyFilters = () => {
    router.get(route('admin.rcp.index'), filterForm.value, {
        preserveState: true,
        preserveScroll: true
    });
};

const resetFilters = () => {
    filterForm.value = {
        user_id: 'all',
        date_from: '',
        date_to: ''
    };
    applyFilters();
};

const calculateTotalShiftHours = (clockIn, clockOut, breakMinutes = 0) => {
    if (!clockOut) return 'W trakcie';
    const start = new Date(clockIn).getTime();
    const end = new Date(clockOut).getTime();
    const minutes = Math.max(0, Math.floor((end - start) / 60000) - Number(breakMinutes || 0));
    return (minutes / 60).toFixed(2) + ' h';
};
</script>

<template>
    <div class="space-y-4">
        <!-- FILTRY TABELI -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-4 rounded-3xl flex flex-wrap gap-3 items-center justify-between shadow-md dark:shadow-xl transition-colors duration-200">
            <div class="flex flex-wrap gap-3 items-center">
                <select 
                    v-model="filterForm.user_id" 
                    @change="applyFilters" 
                    class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 text-xs text-slate-900 dark:text-white rounded-xl p-2.5 focus:border-amber-500 focus:outline-none transition-colors cursor-pointer"
                >
                    <option value="all" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">Wszyscy Pracownicy</option>
                    <option v-for="u in users" :key="u.id" :value="u.id" class="bg-white dark:bg-slate-900 text-slate-900 dark:text-white">{{ u.name }}</option>
                </select>

                <input 
                    v-model="filterForm.date_from" 
                    @change="applyFilters" 
                    type="date" 
                    class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 text-xs text-slate-900 dark:text-white rounded-xl p-2.5 focus:border-amber-500 focus:outline-none transition-colors" 
                />

                <input 
                    v-model="filterForm.date_to" 
                    @change="applyFilters" 
                    type="date" 
                    class="bg-slate-50 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 text-xs text-slate-900 dark:text-white rounded-xl p-2.5 focus:border-amber-500 focus:outline-none transition-colors" 
                />

                <button
                    v-if="filterForm.user_id !== 'all' || filterForm.date_from || filterForm.date_to"
                    type="button"
                    @click="resetFilters"
                    class="text-xs font-bold text-slate-500 hover:text-amber-600 px-2 py-1 transition cursor-pointer"
                >
                    Wyczyść filtry
                </button>
            </div>
        </div>

        <!-- TABELA HISTORII -->
        <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl overflow-hidden shadow-md dark:shadow-2xl transition-colors duration-200">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-50 dark:bg-[#0B0F19] text-slate-600 dark:text-slate-400 font-bold uppercase tracking-wider border-b border-slate-200 dark:border-slate-800">
                            <th class="p-4">Pracownik</th>
                            <th class="p-4">Rozpoczęcie</th>
                            <th class="p-4">Zakończenie</th>
                            <th class="p-4">Przerwa</th>
                            <th class="p-4">Łączny Czas</th>
                            <th class="p-4 text-right">Akcje</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-slate-800/60 font-medium">
                        <tr v-for="s in shifts?.data" :key="s.id" class="hover:bg-slate-50 dark:hover:bg-slate-800/40 transition-colors">
                            <td class="p-4">
                                <div class="font-bold text-slate-900 dark:text-white flex items-center gap-2">
                                    <span>{{ s.user?.name }}</span>
                                    <span
                                        v-if="s.status === 'corrected'"
                                        class="text-[9px] font-black uppercase px-1.5 py-0.5 rounded bg-amber-500/15 text-amber-700 dark:text-amber-400 border border-amber-500/30"
                                    >
                                        Korekta
                                    </span>
                                </div>
                                <p v-if="s.notes" class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                    {{ s.notes }}
                                </p>
                            </td>
                            <td class="p-4 font-mono text-slate-600 dark:text-slate-300">{{new Date(s.clock_in).toLocaleString('pl-PL', {
                                year: 'numeric',
                                month: '2-digit',
                                day: '2-digit',
                                hour: '2-digit',
                                minute: '2-digit',
                            }) }}</td>
                            <td class="p-4 font-mono text-slate-600 dark:text-slate-300">{{ s.clock_out ? new Date(s.clock_out).toLocaleString('pl-PL') : '---' }}</td>
                            <td class="p-4 font-mono text-slate-500 dark:text-slate-400">{{ s.break_minutes }} min</td>
                            <td class="p-4 font-mono font-bold text-amber-600 dark:text-amber-400">
                                {{ calculateTotalShiftHours(s.clock_in, s.clock_out, s.break_minutes) }}
                            </td>
                            <td class="p-4 text-right">
                                <button 
                                    type="button"
                                    @click="$emit('edit-shift', s)" 
                                    class="bg-slate-100 hover:bg-slate-200 dark:bg-slate-800 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 px-3 py-1.5 rounded-xl text-[10px] font-bold uppercase transition inline-flex items-center space-x-1 cursor-pointer border border-slate-200 dark:border-slate-700"
                                >
                                    <Pencil class="w-3 h-3 text-amber-500" />
                                    <span>Korekta</span>
                                </button>
                            </td>
                        </tr>
                        <tr v-if="!shifts?.data || shifts.data.length === 0">
                            <td colspan="6" class="p-8 text-center italic text-slate-400 dark:text-slate-500">Brak historii wpisów dla wybranych filtrów.</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- PAGINACJA -->
            <div
                v-if="shifts?.links && shifts.links.length > 3"
                class="px-4 py-3 border-t border-slate-200 dark:border-slate-800 flex flex-wrap items-center justify-end gap-1.5"
            >
                <template v-for="(link, index) in shifts.links" :key="index">
                    <Link
                        v-if="link.url"
                        :href="link.url"
                        preserve-scroll
                        preserve-state
                        v-html="link.label"
                        :class="[
                            'px-3 py-1.5 rounded-lg text-xs font-bold border transition',
                            link.active
                                ? 'bg-amber-500 text-slate-950 border-amber-500'
                                : 'bg-slate-50 dark:bg-[#0B0F19] text-slate-600 dark:text-slate-400 border-slate-200 dark:border-slate-800 hover:border-amber-500'
                        ]"
                    />
                    <span
                        v-else
                        v-html="link.label"
                        class="px-3 py-1.5 rounded-lg text-xs text-slate-400 dark:text-slate-600 border border-transparent"
                    />
                </template>
            </div>
        </div>
    </div>
</template>