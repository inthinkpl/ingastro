<script setup>
import { ref, computed, onMounted } from 'vue';
import axios from 'axios';
import {
    TrendingUp, TrendingDown, Users, UserMinus, Wallet,
    Download, BarChart3, Layers, ArrowUpRight, Sparkles, RefreshCw
} from 'lucide-vue-next';

const props = defineProps({
    initialAnalytics: {
        type: Object,
        default: () => null
    },
    authRole: {
        type: String,
        default: 'support'
    }
});

const analytics = ref(props.initialAnalytics);
const selectedMonths = ref(props.initialAnalytics?.period_months || 12);
const isLoading = ref(false);
const hoveredPointIndex = ref(null);

const kpis = computed(() => analytics.value?.kpis || {});
const history = computed(() => analytics.value?.history || []);
const modules = computed(() => analytics.value?.module_leaderboard || []);

const formatPln = (val, decimals = 2) => {
    return Number(val || 0).toLocaleString('pl-PL', {
        minimumFractionDigits: decimals,
        maximumFractionDigits: decimals
    });
};

const fetchAnalytics = async (months) => {
    isLoading.value = true;
    try {
        const res = await axios.get(route('central.admin.analytics.index'), {
            params: { months }
        });
        analytics.value = res.data;
    } catch (e) {
        console.error('Błąd ładowania analityki SaaS:', e);
    } finally {
        isLoading.value = false;
    }
};

const changePeriod = async (months) => {
    if (selectedMonths.value === months || isLoading.value) return;
    selectedMonths.value = months;
    await fetchAnalytics(months);
};

onMounted(() => {
    if (!analytics.value) {
        fetchAnalytics(selectedMonths.value);
    }
});

const chartGeometry = computed(() => {
    const pts = history.value;
    const width = 760;
    const height = 220;
    const padX = 28;
    const padY = 24;

    if (!pts.length) {
        return { width, height, points: [], linePath: '', areaPath: '', maxVal: 0 };
    }

    const maxVal = Math.max(...pts.map(p => Number(p.mrr || 0)), 100);
    const usableW = width - padX * 2;
    const usableH = height - padY * 2;

    const points = pts.map((item, idx) => {
        const x = pts.length === 1
            ? width / 2
            : padX + (idx / (pts.length - 1)) * usableW;
        const ratio = Number(item.mrr || 0) / maxVal;
        const y = height - padY - ratio * usableH;

        return {
            ...item,
            x,
            y,
            index: idx
        };
    });

    const linePath = points
        .map((p, i) => `${i === 0 ? 'M' : 'L'} ${p.x.toFixed(1)} ${p.y.toFixed(1)}`)
        .join(' ');

    const firstX = points[0].x.toFixed(1);
    const lastX = points[points.length - 1].x.toFixed(1);
    const baseY = (height - padY).toFixed(1);
    const areaPath = `${linePath} L ${lastX} ${baseY} L ${firstX} ${baseY} Z`;

    return { width, height, points, linePath, areaPath, maxVal };
});

const activePoint = computed(() => {
    const pts = chartGeometry.value.points;
    if (!pts.length) return null;
    if (hoveredPointIndex.value !== null && pts[hoveredPointIndex.value]) {
        return pts[hoveredPointIndex.value];
    }
    return pts[pts.length - 1];
});
</script>

<template>
    <div class="space-y-6">
        <!-- NAGŁÓWEK I KONTROLKI -->
        <div class="bg-white border border-slate-200 rounded-2xl p-6 flex flex-col md:flex-row md:items-center justify-between gap-4 shadow-sm">
            <div class="flex items-center space-x-3.5">
                <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-600">
                    <BarChart3 class="w-6 h-6" />
                </div>
                <div>
                    <h2 class="text-lg font-black text-slate-900 tracking-tight">Analityka Zarządcza SaaS (MRR / ARR / Churn)</h2>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Przychody cykliczne, konwersja lejka Trial → Płatny, retencja oraz udział modułów A la Carte.
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <div class="inline-flex rounded-xl bg-slate-100 p-1 border border-slate-200">
                    <button
                        type="button"
                        @click="changePeriod(6)"
                        :class="selectedMonths === 6 ? 'bg-amber-500 text-slate-950 font-black shadow-sm' : 'text-slate-600 hover:text-slate-900 font-bold'"
                        class="px-3 py-1.5 rounded-lg text-xs uppercase tracking-wider transition cursor-pointer"
                    >
                        6 mies.
                    </button>
                    <button
                        type="button"
                        @click="changePeriod(12)"
                        :class="selectedMonths === 12 ? 'bg-amber-500 text-slate-950 font-black shadow-sm' : 'text-slate-600 hover:text-slate-900 font-bold'"
                        class="px-3 py-1.5 rounded-lg text-xs uppercase tracking-wider transition cursor-pointer"
                    >
                        12 mies.
                    </button>
                </div>

                <a
                    v-if="authRole === 'owner'"
                    :href="route('central.admin.analytics.export', { months: selectedMonths })"
                    class="inline-flex items-center space-x-2 px-4 py-2 rounded-xl bg-slate-900 hover:bg-slate-800 text-white text-xs font-bold uppercase tracking-wider transition shadow-sm"
                >
                    <Download class="w-3.5 h-3.5 text-amber-400" />
                    <span>Eksport CSV</span>
                </a>
            </div>
        </div>

        <!-- 4 GŁÓWNE KARTY KPI -->
        <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-4">
            <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">MRR (Netto)</span>
                    <span
                        :class="(kpis.mrr_growth_pct || 0) >= 0 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-red-50 text-red-700 border-red-200'"
                        class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold border inline-flex items-center gap-1"
                    >
                        <TrendingUp v-if="(kpis.mrr_growth_pct || 0) >= 0" class="w-3 h-3" />
                        <TrendingDown v-else class="w-3 h-3" />
                        {{ (kpis.mrr_growth_pct || 0) >= 0 ? '+' : '' }}{{ kpis.mrr_growth_pct || 0 }}% m/m
                    </span>
                </div>
                <div class="text-2xl font-black font-mono text-amber-600">
                    {{ formatPln(kpis.mrr) }} <span class="text-xs font-sans text-slate-500">PLN</span>
                </div>
                <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
                    <span class="text-slate-500">Prognoza roczna ARR:</span>
                    <span class="font-mono font-bold text-slate-900">{{ formatPln(kpis.arr, 0) }} PLN</span>
                </div>
            </div>

            <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Konwersja Trial → Płatny</span>
                    <div class="p-1.5 rounded-lg bg-emerald-50 text-emerald-600">
                        <ArrowUpRight class="w-4 h-4" />
                    </div>
                </div>
                <div class="text-2xl font-black font-mono text-emerald-600">
                    {{ kpis.conversion_rate || 0 }}%
                </div>
                <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
                    <span class="text-slate-500">Płacących / Wszystkie:</span>
                    <span class="font-mono font-bold text-slate-900">{{ kpis.converted_count || 0 }} / {{ kpis.total_tenants || 0 }}</span>
                </div>
            </div>

            <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Churn Rate (30 dni)</span>
                    <div class="p-1.5 rounded-lg bg-red-50 text-red-600">
                        <UserMinus class="w-4 h-4" />
                    </div>
                </div>
                <div class="text-2xl font-black font-mono" :class="(kpis.churn_rate || 0) > 5 ? 'text-red-600' : 'text-slate-900'">
                    {{ kpis.churn_rate || 0 }}%
                </div>
                <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
                    <span class="text-slate-500">Odejścia w ost. 30 dniach:</span>
                    <span class="font-mono font-bold text-slate-800">{{ kpis.churned_30d_count || 0 }} lok.</span>
                </div>
            </div>

            <div class="bg-white border border-slate-200 rounded-2xl p-5 space-y-3 shadow-sm">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">ARPU (Śr. przychód / lokal)</span>
                    <div class="p-1.5 rounded-lg bg-blue-50 text-blue-600">
                        <Wallet class="w-4 h-4" />
                    </div>
                </div>
                <div class="text-2xl font-black font-mono text-slate-900">
                    {{ formatPln(kpis.arpu) }} <span class="text-xs font-sans text-slate-500">PLN</span>
                </div>
                <div class="pt-2 border-t border-slate-100 flex items-center justify-between text-xs">
                    <span class="text-slate-500">Aktywni płatni / Trial:</span>
                    <span class="font-mono font-bold text-amber-600">{{ kpis.paying_tenants || 0 }} / {{ kpis.trial_tenants || 0 }}</span>
                </div>
            </div>
        </div>

        <!-- WYKRES HISTORII MRR/ARR + STRUKTURA BAZY -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 bg-white border border-slate-200 rounded-2xl p-6 space-y-4 shadow-sm">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-black uppercase tracking-wider text-slate-900 flex items-center gap-2">
                            <span>Historia MRR & ARR ({{ selectedMonths }} mies.)</span>
                            <RefreshCw v-if="isLoading" class="w-3.5 h-3.5 text-amber-500 animate-spin" />
                        </h3>
                        <p class="text-xs text-slate-500">Najedź na punkt na wykresie, aby sprawdzić szczegóły miesiąca.</p>
                    </div>

                    <div v-if="activePoint" class="bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2 text-right">
                        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-500">{{ activePoint.label }}</div>
                        <div class="text-sm font-black font-mono text-amber-600">
                            MRR: {{ formatPln(activePoint.mrr) }} zł
                            <span class="text-[11px] text-slate-500 font-normal ml-1.5">(ARR: {{ formatPln(activePoint.arr, 0) }} zł)</span>
                        </div>
                    </div>
                </div>

                <div class="w-full overflow-x-auto pt-2">
                    <svg
                        :viewBox="`0 0 ${chartGeometry.width} ${chartGeometry.height}`"
                        class="w-full h-56 overflow-visible select-none"
                    >
                        <defs>
                            <linearGradient id="mrrAreaGrad" x1="0" y1="0" x2="0" y2="1">
                                <stop offset="0%" stop-color="#f59e0b" stop-opacity="0.28" />
                                <stop offset="100%" stop-color="#f59e0b" stop-opacity="0.0" />
                            </linearGradient>
                        </defs>

                        <line x1="28" y1="24" :x2="chartGeometry.width - 28" y2="24" stroke="#e2e8f0" stroke-dasharray="4 4" />
                        <line x1="28" y1="110" :x2="chartGeometry.width - 28" y2="110" stroke="#e2e8f0" stroke-dasharray="4 4" />
                        <line x1="28" y1="196" :x2="chartGeometry.width - 28" y2="196" stroke="#cbd5e1" />

                        <path v-if="chartGeometry.areaPath" :d="chartGeometry.areaPath" fill="url(#mrrAreaGrad)" />
                        <path
                            v-if="chartGeometry.linePath"
                            :d="chartGeometry.linePath"
                            fill="none"
                            stroke="#d97706"
                            stroke-width="3"
                            stroke-linecap="round"
                            stroke-linejoin="round"
                        />

                        <g
                            v-for="pt in chartGeometry.points"
                            :key="pt.ym"
                            class="cursor-pointer"
                            @mouseenter="hoveredPointIndex = pt.index"
                        >
                            <circle
                                :cx="pt.x"
                                :cy="pt.y"
                                :r="activePoint?.ym === pt.ym ? 6 : 4"
                                :fill="activePoint?.ym === pt.ym ? '#f59e0b' : '#ffffff'"
                                stroke="#d97706"
                                stroke-width="2.5"
                            />
                            <text
                                :x="pt.x"
                                y="214"
                                text-anchor="middle"
                                class="fill-slate-500 text-[10px] font-mono"
                            >
                                {{ pt.short_label }}
                            </text>
                        </g>
                    </svg>
                </div>

                <div v-if="activePoint" class="grid grid-cols-3 gap-3 pt-2 border-t border-slate-100 text-xs">
                    <div class="bg-slate-50 rounded-xl p-3 border border-slate-200/80">
                        <div class="text-slate-500 text-[10px] uppercase font-bold">Faktury VAT (Brutto)</div>
                        <div class="font-mono font-bold text-emerald-600 mt-0.5">{{ formatPln(activePoint.invoiced_gross) }} zł</div>
                    </div>
                    <div class="bg-slate-50 rounded-xl p-3 border border-slate-200/80">
                        <div class="text-slate-500 text-[10px] uppercase font-bold">Aktywne lokale</div>
                        <div class="font-mono font-bold text-slate-900 mt-0.5">{{ activePoint.active_tenants }}</div>
                    </div>
                    <div class="bg-slate-50 rounded-xl p-3 border border-slate-200/80">
                        <div class="text-slate-500 text-[10px] uppercase font-bold">Nowe rejestracje</div>
                        <div class="font-mono font-bold text-amber-600 mt-0.5">+{{ activePoint.new_signups }}</div>
                    </div>
                </div>
            </div>

            <!-- STRUKTURA BAZY LOKALI -->
            <div class="bg-white border border-slate-200 rounded-2xl p-6 flex flex-col justify-between space-y-5 shadow-sm">
                <div class="space-y-4">
                    <div class="flex items-center space-x-2">
                        <Users class="w-4 h-4 text-amber-600" />
                        <h3 class="text-sm font-black uppercase tracking-wider text-slate-900">Struktura Bazy Lokali</h3>
                    </div>

                    <div class="space-y-3 text-xs">
                        <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 flex items-center justify-between">
                            <div>
                                <div class="font-bold text-emerald-900">Aktywni Płatni (Active)</div>
                                <div class="text-[11px] text-emerald-700">Generują bieżący MRR</div>
                            </div>
                            <span class="text-xl font-black font-mono text-emerald-700">{{ kpis.paying_tenants || 0 }}</span>
                        </div>

                        <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 flex items-center justify-between">
                            <div>
                                <div class="font-bold text-amber-900">Okres Próbny (Trial)</div>
                                <div class="text-[11px] text-amber-700">Potencjał konwersji</div>
                            </div>
                            <span class="text-xl font-black font-mono text-amber-700">{{ kpis.trial_tenants || 0 }}</span>
                        </div>

                        <div class="p-3.5 rounded-xl bg-red-50 border border-red-200 flex items-center justify-between">
                            <div>
                                <div class="font-bold text-red-900">Wygaśnięte / Archiwum</div>
                                <div class="text-[11px] text-red-700">Wymagają reaktywacji</div>
                            </div>
                            <span class="text-xl font-black font-mono text-red-700">{{ kpis.churned_total || 0 }}</span>
                        </div>
                    </div>
                </div>

                <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 text-[11px] text-slate-600 space-y-1">
                    <div class="font-bold text-slate-900 flex items-center gap-1.5">
                        <Sparkles class="w-3.5 h-3.5 text-amber-500" />
                        <span>Potencjał konwersji Trial</span>
                    </div>
                    <p>
                        Przy bieżącym ARPU (<strong class="text-slate-900 font-mono">{{ formatPln(kpis.arpu) }} zł</strong>), konwersja wszystkich lokali z trialu zwiększy MRR o
                        <strong class="text-amber-600 font-mono">+{{ formatPln((kpis.trial_tenants || 0) * (kpis.arpu || 0)) }} zł</strong>.
                    </p>
                </div>
            </div>
        </div>

        <!-- RANKING MODUŁÓW WG PRZYCHODU MRR -->
        <div class="bg-white border border-slate-200 rounded-2xl p-6 space-y-4 shadow-sm">
            <div class="flex items-center justify-between border-b border-slate-100 pb-4">
                <div class="flex items-center space-x-2.5">
                    <Layers class="w-5 h-5 text-amber-600" />
                    <div>
                        <h3 class="text-sm font-black uppercase tracking-wider text-slate-900">Przychód i Adopcja Modułów (A la Carte)</h3>
                        <p class="text-xs text-slate-500">Udział poszczególnych modułów w miesięcznym przychodzie cyklicznym MRR.</p>
                    </div>
                </div>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs text-slate-700">
                    <thead class="bg-slate-50 text-slate-500 font-bold uppercase border-b border-slate-200">
                        <tr>
                            <th class="p-3">Moduł</th>
                            <th class="p-3">Cena / mies.</th>
                            <th class="p-3">Aktywne lokale</th>
                            <th class="p-3">Adopcja</th>
                            <th class="p-3">Udział w MRR</th>
                            <th class="p-3 text-right">MRR Modułu</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-for="mod in modules" :key="mod.key" class="hover:bg-slate-50 transition">
                            <td class="p-3 font-bold text-slate-900">{{ mod.name }}</td>
                            <td class="p-3 font-mono text-slate-500">{{ formatPln(mod.price_monthly) }} zł</td>
                            <td class="p-3 font-mono font-bold text-slate-900">{{ mod.active_count }}</td>
                            <td class="p-3 font-mono text-slate-600">{{ mod.adoption_pct }}%</td>
                            <td class="p-3 w-48">
                                <div class="flex items-center gap-2">
                                    <div class="flex-1 h-2 bg-slate-100 rounded-full overflow-hidden border border-slate-200">
                                        <div
                                            class="h-full bg-amber-500 rounded-full transition-all duration-300"
                                            :style="{ width: `${Math.min(100, mod.revenue_pct)}%` }"
                                        ></div>
                                    </div>
                                    <span class="font-mono text-[11px] text-slate-500 w-10 text-right">{{ mod.revenue_pct }}%</span>
                                </div>
                            </td>
                            <td class="p-3 text-right font-mono font-black text-amber-600">
                                {{ formatPln(mod.mrr_share) }} zł
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>