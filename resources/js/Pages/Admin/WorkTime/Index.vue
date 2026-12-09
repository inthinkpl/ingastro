<script setup>
import { ref } from 'vue';
import { Head } from '@inertiajs/vue3';
import AuthenticatedLayout from '@/Layouts/AuthenticatedLayout.vue';
import { Clock, Users, Calendar, Plus, Download, DollarSign } from 'lucide-vue-next';

// Partials
import ActiveShiftsCards from './Partials/ActiveShiftsCards.vue';
import WorkHistoryTable from './Partials/WorkHistoryTable.vue';
import ManualShiftModal from './Partials/ManualShiftModal.vue';

const props = defineProps({
    activeShifts: Array,   // Obecnie pracujący na żywo
    historyShifts: Object, // Paginowana historia zmian
    users: Array,          // Lista pracowników do filtrów
    stats: Object,         // Dzisiejsze podsumowania (np. łączny czas, szacowany koszt)
    filters: Object
});

const hasHistoryQuery = Boolean(
    props.filters?.user_id ||
    props.filters?.date_from ||
    props.filters?.date_to ||
    (props.historyShifts?.current_page && props.historyShifts.current_page > 1)
);

const activeTab = ref(hasHistoryQuery ? 'history' : 'live'); // 'live' | 'history'
const isManualModalOpen = ref(false);
const selectedShiftToEdit = ref(null);

const handleOpenCreateShift = () => {
    selectedShiftToEdit.value = null;
    isManualModalOpen.value = true;
};

const handleOpenEditShift = (shift) => {
    selectedShiftToEdit.value = shift;
    isManualModalOpen.value = true;
};

const handleExportCsv = () => {
    window.location.href = route('admin.rcp.export', props.filters);
};
</script>

<template>
    <Head title="Rejestracja Czasu Pracy (RCP)" />

    <AuthenticatedLayout>
        <div class="p-6 max-w-7xl mx-auto space-y-6 font-sans bg-slate-100 dark:bg-[#0B0F19] text-slate-800 dark:text-slate-300 min-h-screen transition-colors duration-200">
            
            <!-- NAGŁÓWEK -->
            <header class="flex flex-col md:flex-row justify-between items-start md:items-center gap-4 border-b border-slate-200 dark:border-slate-800 pb-4">
                <div class="flex items-center space-x-3">
                    <div class="h-10 w-10 rounded-2xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-600 dark:text-amber-500">
                        <Clock class="w-6 h-6" />
                    </div>
                    <div>
                        <h1 class="text-xl font-black text-amber-600 dark:text-amber-500 uppercase tracking-wider">Ewidencja i Czas Pracy (RCP)</h1>
                        <p class="text-xs text-slate-500 dark:text-slate-400">Karta obecności na żywo, rozliczenia godzinowe i historia zmian zespołu.</p>
                    </div>
                </div>

                <div class="flex items-center space-x-2">
                    <button 
                        type="button"
                        @click="handleExportCsv"
                        class="bg-white dark:bg-slate-900 hover:bg-slate-50 dark:hover:bg-slate-800 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-slate-800 px-3.5 py-2 rounded-xl text-xs font-bold uppercase transition flex items-center space-x-2 cursor-pointer shadow-sm"
                    >
                        <Download class="w-4 h-4 text-emerald-600 dark:text-emerald-400" />
                        <span>Eksport CSV</span>
                    </button>

                    <button 
                        type="button"
                        @click="handleOpenCreateShift"
                        class="bg-gradient-to-r from-red-600 to-amber-500 hover:from-red-700 hover:to-amber-600 text-white font-bold text-xs uppercase tracking-wider px-4 py-2 rounded-xl transition shadow-lg flex items-center space-x-2 cursor-pointer"
                    >
                        <Plus class="w-4 h-4" />
                        <span>Ręczny Wpis Zmiany</span>
                    </button>
                </div>
            </header>

            <!-- KOMUNIKATY FLASH -->
            <div
                v-if="$page.props.flash?.success"
                class="bg-emerald-50 dark:bg-emerald-950/60 border border-emerald-200 dark:border-emerald-900 text-emerald-700 dark:text-emerald-400 px-4 py-3 rounded-2xl text-xs font-bold"
            >
                {{ $page.props.flash.success }}
            </div>

            <div
                v-if="$page.props.flash?.error"
                class="bg-red-50 dark:bg-red-950/60 border border-red-200 dark:border-red-900 text-red-700 dark:text-red-400 px-4 py-3 rounded-2xl text-xs font-bold"
            >
                {{ $page.props.flash.error }}
            </div>

            <!-- PODSUMOWANIE DZISIEJSZEGO DNIA (KPI) -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-4 rounded-2xl flex items-center space-x-4 shadow-md dark:shadow-xl transition-colors duration-200">
                    <div class="bg-emerald-500/10 p-3 rounded-xl text-emerald-600 dark:text-emerald-400 border border-emerald-500/20">
                        <Users class="w-5 h-5" />
                    </div>
                    <div>
                        <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase block">Obecnie w pracy</span>
                        <span class="text-xl font-black text-slate-900 dark:text-white font-mono">{{ activeShifts?.length || 0 }} os.</span>
                    </div>
                </div>

                <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-4 rounded-2xl flex items-center space-x-4 shadow-md dark:shadow-xl transition-colors duration-200">
                    <div class="bg-amber-500/10 p-3 rounded-xl text-amber-600 dark:text-amber-500 border border-amber-500/20">
                        <Clock class="w-5 h-5" />
                    </div>
                    <div>
                        <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase block">Godziny Dzisiaj (Razem)</span>
                        <span class="text-xl font-black text-amber-600 dark:text-amber-400 font-mono">{{ stats?.total_hours_today || '0.0' }} h</span>
                    </div>
                </div>

                <div class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 p-4 rounded-2xl flex items-center space-x-4 shadow-md dark:shadow-xl transition-colors duration-200">
                    <div class="bg-purple-500/10 p-3 rounded-xl text-purple-600 dark:text-purple-400 border border-purple-500/20">
                        <DollarSign class="w-5 h-5" />
                    </div>
                    <div>
                        <span class="text-[10px] font-bold text-slate-500 dark:text-slate-400 uppercase block">Estymowany Koszt Pracy</span>
                        <span class="text-xl font-black text-purple-600 dark:text-purple-400 font-mono">{{ Number(stats?.labor_cost_today || 0).toFixed(2) }} zł</span>
                    </div>
                </div>
            </div>

            <!-- PODMENU / PRZEŁĄCZNIK ZAKŁADEK -->
            <div class="flex border-b border-slate-200 dark:border-slate-800 space-x-4">
                <button 
                    type="button"
                    @click="activeTab = 'live'"
                    :class="activeTab === 'live' ? 'border-amber-600 dark:border-amber-500 text-amber-600 dark:text-amber-500' : 'border-transparent text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                    class="pb-3 text-xs font-bold uppercase tracking-wider border-b-2 transition flex items-center space-x-2 cursor-pointer"
                >
                    <Users class="w-4 h-4" />
                    <span>Na żywo w lokalu ({{ activeShifts?.length || 0 }})</span>
                </button>

                <button 
                    type="button"
                    @click="activeTab = 'history'"
                    :class="activeTab === 'history' ? 'border-amber-600 dark:border-amber-500 text-amber-600 dark:text-amber-500' : 'border-transparent text-slate-500 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                    class="pb-3 text-xs font-bold uppercase tracking-wider border-b-2 transition flex items-center space-x-2 cursor-pointer"
                >
                    <Calendar class="w-4 h-4" />
                    <span>Historia & Ewidencja Zmian</span>
                </button>
            </div>

            <!-- ZAWARTOŚĆ ZAKŁADEK -->
            <div v-if="activeTab === 'live'">
                <ActiveShiftsCards :shifts="activeShifts" />
            </div>

            <div v-else>
                <WorkHistoryTable 
                    :shifts="historyShifts"
                    :users="users"
                    :filters="filters"
                    @edit-shift="handleOpenEditShift"
                />
            </div>

            <!-- MODAL RĘCZNEJ EDYCJI ZMIANY -->
            <ManualShiftModal 
                :is-open="isManualModalOpen"
                :shift="selectedShiftToEdit"
                :users="users"
                @close="isManualModalOpen = false"
            />

        </div>
    </AuthenticatedLayout>
</template>