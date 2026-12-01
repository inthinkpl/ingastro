<script setup>
import { computed, ref } from 'vue';
import { Link } from '@inertiajs/vue3';
import { CheckCircle2, Circle, ArrowRight, Rocket, X } from 'lucide-vue-next';

const props = defineProps({
    onboarding: {
        type: Object,
        required: true
    }
});

const isDismissed = ref(localStorage.getItem('ingastro_onboarding_dismissed') === '1');

const progressPercent = computed(() => {
    if (!props.onboarding?.total) return 0;
    return Math.round((props.onboarding.completed / props.onboarding.total) * 100);
});

const isAllCompleted = computed(() => props.onboarding.completed >= props.onboarding.total);

const dismissChecklist = () => {
    localStorage.setItem('ingastro_onboarding_dismissed', '1');
    isDismissed.value = true;
};
</script>

<template>
    <div
        v-if="onboarding && !isDismissed && !isAllCompleted"
        class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-3xl p-6 shadow-xl space-y-5 transition-colors duration-200"
    >
        <!-- NAGŁÓWEK + PASEK POSTĘPU -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-slate-100 dark:border-slate-800 pb-4">
            <div class="flex items-center space-x-3">
                <div class="h-10 w-10 rounded-2xl bg-amber-500/10 border border-amber-500/20 flex items-center justify-center text-amber-600 dark:text-amber-500 shrink-0">
                    <Rocket class="w-5 h-5" />
                </div>
                <div>
                    <h2 class="text-sm font-black uppercase tracking-wider text-slate-900 dark:text-white">
                        Szybki Start Lokalu ({{ onboarding.completed }}/{{ onboarding.total }})
                    </h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">
                        Dokończ poniższe kroki, aby uruchomić sprzedaż online i obsługę zamówień.
                    </p>
                </div>
            </div>

            <div class="flex items-center space-x-3">
                <div class="w-32 bg-slate-100 dark:bg-[#0B0F19] h-2.5 rounded-full overflow-hidden border border-slate-200 dark:border-slate-800">
                    <div
                        class="bg-gradient-to-r from-red-600 to-amber-500 h-full transition-all duration-300"
                        :style="{ width: progressPercent + '%' }"
                    ></div>
                </div>
                <span class="text-xs font-mono font-bold text-amber-600 dark:text-amber-400">{{ progressPercent }}%</span>
                <button
                    type="button"
                    @click="dismissChecklist"
                    class="text-slate-400 hover:text-slate-600 dark:hover:text-white p-1 cursor-pointer transition"
                    title="Ukryj checklistę"
                >
                    <X class="w-4 h-4" />
                </button>
            </div>
        </div>

        <!-- LISTA KROKÓW -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div
                v-for="step in onboarding.steps"
                :key="step.key"
                :class="step.completed
                    ? 'bg-emerald-50/50 dark:bg-emerald-950/20 border-emerald-200/80 dark:border-emerald-900/60'
                    : 'bg-slate-50 dark:bg-[#0B0F19] border-slate-200 dark:border-slate-800'"
                class="p-4 rounded-2xl border flex items-start justify-between gap-3 transition"
            >
                <div class="flex items-start space-x-3">
                    <CheckCircle2 v-if="step.completed" class="w-5 h-5 text-emerald-500 shrink-0 mt-0.5" />
                    <Circle v-else class="w-5 h-5 text-slate-400 dark:text-slate-600 shrink-0 mt-0.5" />
                    <div>
                        <h3
                            :class="step.completed ? 'line-through text-slate-500 dark:text-slate-500' : 'text-slate-900 dark:text-white'"
                            class="text-xs font-bold"
                        >
                            {{ step.title }}
                        </h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 leading-relaxed">
                            {{ step.description }}
                        </p>
                    </div>
                </div>

                <Link
                    v-if="!step.completed"
                    :href="step.route"
                    class="shrink-0 bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold text-[10px] uppercase tracking-wider px-3 py-1.5 rounded-xl flex items-center space-x-1 transition"
                >
                    <span>{{ step.cta }}</span>
                    <ArrowRight class="w-3 h-3" />
                </Link>
            </div>
        </div>
    </div>
</template>