<script setup>
import { ref, onMounted, onUnmounted } from 'vue';

defineProps({
    shifts: {
        type: Array,
        default: () => [],
    },
});

const nowTick = ref(Date.now());
let timer = null;

onMounted(() => {
    timer = setInterval(() => {
        nowTick.value = Date.now();
    }, 30000);
});

onUnmounted(() => {
    if (timer) clearInterval(timer);
});

const calculateLiveDuration = (shift) => {
    const start = new Date(shift.clock_in).getTime();
    const effectiveEnd =
        shift.status === 'on_break' && shift.break_start_at
            ? new Date(shift.break_start_at).getTime()
            : nowTick.value;

    const totalSec = Math.max(
        0,
        Math.floor((effectiveEnd - start) / 1000) - (Number(shift.break_minutes || 0) * 60)
    );

    const hours = Math.floor(totalSec / 3600);
    const minutes = Math.floor((totalSec % 3600) / 60);
    return `${hours}h ${minutes}m`;
};

const getRoleBadge = (role) => {
    switch (role) {
        case 'admin':
            return {
                label: 'Admin',
                class: 'text-red-700 dark:text-red-400 bg-red-50 dark:bg-red-950/60 border-red-200 dark:border-red-900',
            };
        case 'manager':
            return {
                label: 'Manager',
                class: 'text-purple-700 dark:text-purple-400 bg-purple-50 dark:bg-purple-950/60 border-purple-200 dark:border-purple-900',
            };
        case 'chef':
            return {
                label: 'Kuchnia',
                class: 'text-blue-700 dark:text-blue-400 bg-blue-50 dark:bg-blue-950/60 border-blue-200 dark:border-blue-900',
            };
        case 'staff':
        case 'waiter':
            return {
                label: 'Kelner / Obsługa',
                class: 'text-amber-700 dark:text-amber-400 bg-amber-50 dark:bg-amber-950/60 border-amber-200 dark:border-amber-900',
            };
        case 'driver':
            return {
                label: 'Kierowca',
                class: 'text-emerald-700 dark:text-emerald-400 bg-emerald-50 dark:bg-emerald-950/60 border-emerald-200 dark:border-emerald-900',
            };
        default:
            return {
                label: role || 'Pracownik',
                class: 'text-slate-600 dark:text-slate-400 bg-slate-100 dark:bg-slate-800 border-slate-200 dark:border-slate-700',
            };
    }
};
</script>

<template>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
        <div
            v-for="shift in shifts"
            :key="shift.id"
            class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-5 space-y-4 shadow-md dark:shadow-xl relative overflow-hidden transition-colors duration-200"
        >
            <!-- WSKAŹNIK STATUSU (PAUZA LUB PRACA) -->
            <div
                :class="shift.status === 'on_break' ? 'bg-amber-500' : 'bg-emerald-500'"
                class="absolute top-0 left-0 right-0 h-1"
            ></div>

            <div class="flex justify-between items-start">
                <div class="flex items-center space-x-3">
                    <div class="h-10 w-10 rounded-2xl bg-slate-100 dark:bg-[#0B0F19] border border-slate-200 dark:border-slate-800 flex items-center justify-center font-bold text-slate-900 dark:text-white font-mono transition-colors">
                        {{ shift.user?.name?.charAt(0) || '?' }}
                    </div>
                    <div>
                        <h4 class="font-bold text-slate-900 dark:text-white text-sm">{{ shift.user?.name }}</h4>
                        <span :class="getRoleBadge(shift.user?.role).class" class="text-[9px] px-2 py-0.5 rounded-md border font-bold uppercase inline-block mt-0.5">
                            {{ getRoleBadge(shift.user?.role).label }}
                        </span>
                    </div>
                </div>

                <span
                    :class="shift.status === 'on_break' ? 'bg-amber-500/10 text-amber-600 dark:text-amber-400 border-amber-500/30' : 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 border-emerald-500/30'"
                    class="px-2.5 py-1 rounded-full text-[10px] font-bold uppercase border"
                >
                    {{ shift.status === 'on_break' ? 'Przerwa' : 'W pracy' }}
                </span>
            </div>

            <div class="bg-slate-50 dark:bg-[#0B0F19] p-3 rounded-2xl border border-slate-200/80 dark:border-slate-800/80 flex justify-between items-center text-xs font-mono transition-colors">
                <div>
                    <span class="text-[9px] text-slate-500 font-bold block uppercase">Rozpoczęcie:</span>
                    <span class="text-slate-700 dark:text-slate-300 font-bold">
                        {{ new Date(shift.clock_in).toLocaleTimeString('pl-PL', { hour: '2-digit', minute: '2-digit' }) }}
                    </span>
                </div>

                <div v-if="shift.break_minutes > 0" class="text-center">
                    <span class="text-[9px] text-slate-500 font-bold block uppercase">Przerwy:</span>
                    <span class="text-slate-600 dark:text-slate-400 font-bold">{{ shift.break_minutes }}m</span>
                </div>

                <div class="text-right">
                    <span class="text-[9px] text-slate-500 font-bold block uppercase">Przepracowano:</span>
                    <span class="text-amber-600 dark:text-amber-400 font-black text-sm">{{ calculateLiveDuration(shift) }}</span>
                </div>
            </div>
        </div>

        <div
            v-if="!shifts || shifts.length === 0"
            class="col-span-full text-center py-12 text-slate-400 dark:text-slate-500 italic bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl shadow-sm transition-colors"
        >
            Brak pracowników obecnie na zmianie w lokalu.
        </div>
    </div>
</template>