<script setup>
import { ref, computed } from 'vue';
import { Calculator, TrendingUp, ArrowRight } from 'lucide-vue-next';

const monthlyDeliveryRevenue = ref(35000);
const portalCommissionPercent = ref(28);
const ingastroMonthlyCost = 249;

const monthlyPortalFee = computed(() =>
    Math.round((monthlyDeliveryRevenue.value * portalCommissionPercent.value) / 100)
);

const monthlySavings = computed(() =>
    Math.max(0, monthlyPortalFee.value - ingastroMonthlyCost)
);

const yearlySavings = computed(() => monthlySavings.value * 12);

const formatPln = (value) =>
    new Intl.NumberFormat('pl-PL', {
        style: 'currency',
        currency: 'PLN',
        maximumFractionDigits: 0,
    }).format(value);
</script>

<template>
    <section id="kalkulator" class="py-16 px-4 max-w-5xl mx-auto">
        <div class="bg-slate-900 border border-slate-800 rounded-3xl p-6 sm:p-10 shadow-2xl grid grid-cols-1 lg:grid-cols-12 gap-8 items-center">
            <div class="lg:col-span-7 space-y-6">
                <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-amber-500/10 border border-amber-500/30 text-amber-400 text-xs font-bold uppercase tracking-wider">
                    <Calculator class="w-3.5 h-3.5" />
                    <span>Kalkulator Oszczędności Restauracji</span>
                </div>

                <h2 class="text-2xl sm:text-3xl font-black text-white leading-tight">
                    Policz, ile oddajesz portalom za dowozy
                </h2>

                <div class="space-y-2">
                    <div class="flex justify-between text-sm">
                        <span class="text-slate-300 font-medium">Miesięczna sprzedaż z dostaw:</span>
                        <span class="text-amber-400 font-mono font-black text-base">
                            {{ formatPln(monthlyDeliveryRevenue) }}
                        </span>
                    </div>
                    <input
                        v-model.number="monthlyDeliveryRevenue"
                        type="range"
                        min="5000"
                        max="150000"
                        step="2500"
                        class="w-full accent-amber-500 cursor-pointer"
                    />
                    <div class="flex justify-between text-[11px] text-slate-500 font-mono">
                        <span>5 000 zł</span>
                        <span>75 000 zł</span>
                        <span>150 000 zł</span>
                    </div>
                </div>

                <div class="space-y-2">
                    <div class="flex justify-between text-sm">
                        <span class="text-slate-300 font-medium">Średnia prowizja portali pośredniczących:</span>
                        <span class="text-red-400 font-mono font-black text-base">
                            {{ portalCommissionPercent }}%
                        </span>
                    </div>
                    <input
                        v-model.number="portalCommissionPercent"
                        type="range"
                        min="15"
                        max="35"
                        step="1"
                        class="w-full accent-amber-500 cursor-pointer"
                    />
                    <div class="flex justify-between text-[11px] text-slate-500 font-mono">
                        <span>15%</span>
                        <span>25%</span>
                        <span>35%</span>
                    </div>
                </div>
            </div>

            <div class="lg:col-span-5 bg-slate-950 border border-slate-800 rounded-2xl p-6 space-y-5">
                <div class="space-y-1">
                    <p class="text-xs uppercase tracking-wider text-slate-400 font-bold">
                        Koszt prowizji portali miesięcznie
                    </p>
                    <p class="text-xl font-mono font-bold text-red-400 line-through">
                        {{ formatPln(monthlyPortalFee) }} / mies.
                    </p>
                </div>

                <div class="pt-3 border-t border-slate-800 space-y-1">
                    <p class="text-xs uppercase tracking-wider text-emerald-400 font-bold flex items-center gap-1.5">
                        <TrendingUp class="w-4 h-4" />
                        <span>Zostaje w Twojej kasie (rocznie)</span>
                    </p>
                    <p class="text-3xl sm:text-4xl font-mono font-black text-white">
                        {{ formatPln(yearlySavings) }}
                    </p>
                    <p class="text-xs text-slate-400">
                        To aż <strong class="text-emerald-400 font-mono">{{ formatPln(monthlySavings) }}</strong> czystego zysku więcej każdego miesiąca.
                    </p>
                </div>

                <a
                    href="https://demo.ingastro.pl"
                    class="w-full bg-amber-500 hover:bg-amber-400 text-slate-950 font-black text-xs uppercase tracking-wider py-3.5 px-4 rounded-xl flex items-center justify-center gap-2 transition shadow-lg"
                >
                    <span>Przetestuj sklep bez prowizji</span>
                    <ArrowRight class="w-4 h-4" />
                </a>
            </div>
        </div>
    </section>
</template>