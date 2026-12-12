<script setup>
import { ref, computed } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import {
    Ticket, Plus, Pencil, Trash2, Copy, Check,
    Sparkles, Power, X, Search, Percent, Coins, Calendar
} from 'lucide-vue-next';

const props = defineProps({
    coupons: {
        type: Array,
        default: () => [],
    },
    modules: {
        type: Array,
        default: () => [],
    },
});

const searchQuery = ref('');
const isModalOpen = ref(false);
const editingCoupon = ref(null);
const copiedCode = ref(null);

const form = useForm({
    code: '',
    name: '',
    discount_type: 'percent',
    discount_value: 20,
    duration_months: 3,
    max_uses: null,
    applicable_modules: [],
    valid_from: '',
    valid_until: '',
    is_active: true,
});

const filteredCoupons = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();
    if (!q) return props.coupons || [];

    return (props.coupons || []).filter((c) =>
        String(c.code || '').toLowerCase().includes(q) ||
        String(c.name || '').toLowerCase().includes(q)
    );
});

const activeCouponsCount = computed(() => {
    return (props.coupons || []).filter((c) => c.is_currently_valid).length;
});

const totalRedemptionsCount = computed(() => {
    return (props.coupons || []).reduce((acc, c) => acc + Number(c.used_count || 0), 0);
});

const moduleNameMap = computed(() => {
    const map = {};
    (props.modules || []).forEach((m) => {
        map[m.key] = m.name;
    });
    return map;
});

const formatMonthsLabel = (months) => {
    if (!months) return 'Na cały okres subskrypcji';
    const m = Number(months);
    if (m === 1) return 'Przez 1. miesiąc';
    if (m >= 2 && m <= 4) return `Przez ${m} miesiące`;
    return `Przez ${m} miesięcy`;
};

const getCouponStatusBadge = (coupon) => {
    if (!coupon.is_active) {
        return {
            label: 'Wyłączony',
            classes: 'bg-slate-100 text-slate-600 border-slate-200',
        };
    }
    if (coupon.max_uses !== null && coupon.used_count >= coupon.max_uses) {
        return {
            label: 'Wyczerpany',
            classes: 'bg-amber-100 text-amber-800 border-amber-200',
        };
    }
    if (!coupon.is_currently_valid) {
        return {
            label: 'Poza zakresem dat',
            classes: 'bg-red-100 text-red-700 border-red-200',
        };
    }
    return {
        label: 'Aktywny',
        classes: 'bg-emerald-100 text-emerald-800 border-emerald-200',
    };
};

const getUsagePercentage = (coupon) => {
    if (!coupon.max_uses || coupon.max_uses <= 0) return 0;
    return Math.min(100, Math.round((coupon.used_count / coupon.max_uses) * 100));
};

const generateRandomCode = () => {
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    let suffix = '';
    for (let i = 0; i < 6; i++) {
        suffix += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    form.code = `INGASTRO-${suffix}`;
};

const openCreateModal = () => {
    editingCoupon.value = null;
    form.reset();
    form.clearErrors();
    form.discount_type = 'percent';
    form.discount_value = 20;
    form.duration_months = 3;
    form.max_uses = null;
    form.applicable_modules = [];
    form.valid_from = '';
    form.valid_until = '';
    form.is_active = true;
    generateRandomCode();
    isModalOpen.value = true;
};

const openEditModal = (coupon) => {
    editingCoupon.value = coupon;
    form.clearErrors();
    form.code = coupon.code;
    form.name = coupon.name;
    form.discount_type = coupon.discount_type;
    form.discount_value = coupon.discount_value;
    form.duration_months = coupon.duration_months;
    form.max_uses = coupon.max_uses;
    form.applicable_modules = Array.isArray(coupon.applicable_modules) ? [...coupon.applicable_modules] : [];
    form.valid_from = coupon.valid_from || '';
    form.valid_until = coupon.valid_until || '';
    form.is_active = Boolean(coupon.is_active);
    isModalOpen.value = true;
};

const closeModal = () => {
    isModalOpen.value = false;
    editingCoupon.value = null;
};

const toggleModuleSelection = (moduleKey) => {
    const idx = form.applicable_modules.indexOf(moduleKey);
    if (idx === -1) {
        form.applicable_modules.push(moduleKey);
    } else {
        form.applicable_modules.splice(idx, 1);
    }
};

const submitForm = () => {
    if (editingCoupon.value) {
        form.put(route('central.admin.coupons.update', editingCoupon.value.id), {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        });
    } else {
        form.post(route('central.admin.coupons.store'), {
            preserveScroll: true,
            onSuccess: () => closeModal(),
        });
    }
};

const toggleCouponStatus = (coupon) => {
    router.patch(route('central.admin.coupons.toggle', coupon.id), {}, {
        preserveScroll: true,
    });
};

const deleteCoupon = (coupon) => {
    if (!confirm(`Czy na pewno chcesz usunąć kod rabatowy ${coupon.code}?`)) return;

    router.delete(route('central.admin.coupons.destroy', coupon.id), {
        preserveScroll: true,
    });
};

const copyCode = async (code) => {
    try {
        await navigator.clipboard.writeText(code);
        copiedCode.value = code;
        setTimeout(() => {
            if (copiedCode.value === code) copiedCode.value = null;
        }, 2000);
    } catch (e) {
        // Fallback ignorowany
    }
};
</script>

<template>
    <div class="space-y-6">
        <!-- GÓRNY PASEK ZARZĄDZANIA KUPONAMI -->
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="flex items-center space-x-3.5">
                <div class="p-3 bg-amber-500/15 text-amber-600 rounded-xl">
                    <Ticket class="w-6 h-6" />
                </div>
                <div>
                    <div class="flex flex-wrap items-center gap-2.5">
                        <h2 class="text-base font-black uppercase tracking-wider text-slate-900">
                            Kody Rabatowe & Promocje Subskrypcyjne
                        </h2>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                            Aktywnych: {{ activeCouponsCount }}
                        </span>
                        <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700 font-mono">
                            Łącznie użyć: {{ totalRedemptionsCount }}
                        </span>
                    </div>
                    <p class="text-xs text-slate-500 mt-0.5">
                        Twórz kody zniżkowe dla nowych lokali oraz kampanii sprzedażowych (rabat % lub kwotowy PLN)
                    </p>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-3">
                <div class="relative min-w-[220px]">
                    <Search class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
                    <input
                        v-model="searchQuery"
                        type="text"
                        placeholder="Szukaj po kodzie lub nazwie..."
                        class="w-full pl-9 pr-3 py-2 text-xs border-slate-200 rounded-xl focus:ring-amber-500 focus:border-amber-500"
                    />
                </div>

                <button
                    type="button"
                    @click="openCreateModal"
                    class="inline-flex items-center justify-center space-x-1.5 px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-md shadow-amber-500/20 cursor-pointer shrink-0"
                >
                    <Plus class="w-4 h-4" />
                    <span>Nowy kod rabatowy</span>
                </button>
            </div>
        </div>

        <!-- TABELA KODÓW RABATOWYCH -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div v-if="filteredCoupons.length === 0" class="p-12 text-center">
                <Ticket class="w-10 h-10 text-slate-300 mx-auto mb-3" />
                <p class="text-sm font-bold text-slate-700">Brak kodów rabatowych</p>
                <p class="text-xs text-slate-500 mt-1">
                    Kliknij „Nowy kod rabatowy”, aby utworzyć pierwszą promocję dla restauracji (pamiętaj o uruchomieniu <code class="font-mono bg-slate-100 px-1.5 py-0.5 rounded">php artisan migrate</code>).
                </p>
            </div>

            <div v-else class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-[11px] font-black uppercase tracking-wider text-slate-500">
                            <th class="py-3.5 px-5">Kod & Kampania</th>
                            <th class="py-3.5 px-4">Wartość rabatu</th>
                            <th class="py-3.5 px-4">Zakres modułów</th>
                            <th class="py-3.5 px-4">Wykorzystanie</th>
                            <th class="py-3.5 px-4">Okres ważności</th>
                            <th class="py-3.5 px-4">Status</th>
                            <th class="py-3.5 px-5 text-right">Akcje</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs">
                        <tr
                            v-for="coupon in filteredCoupons"
                            :key="coupon.id"
                            class="hover:bg-slate-50/80 transition"
                        >
                            <!-- KOD I NAZWA -->
                            <td class="py-4 px-5">
                                <div class="flex items-center space-x-2">
                                    <span class="px-2.5 py-1 rounded-lg bg-slate-900 text-amber-400 font-mono font-black text-xs tracking-wider">
                                        {{ coupon.code }}
                                    </span>
                                    <button
                                        type="button"
                                        @click="copyCode(coupon.code)"
                                        class="p-1.5 rounded-lg bg-slate-100 hover:bg-amber-100 text-slate-600 hover:text-amber-800 transition cursor-pointer"
                                        title="Skopiuj kod do schowka"
                                    >
                                        <Check v-if="copiedCode === coupon.code" class="w-3.5 h-3.5 text-emerald-600" />
                                        <Copy v-else class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                                <div class="text-xs font-bold text-slate-700 mt-1">
                                    {{ coupon.name }}
                                </div>
                            </td>

                            <!-- WARTOŚĆ RABATU -->
                            <td class="py-4 px-4 whitespace-nowrap">
                                <div class="inline-flex items-center space-x-1 font-mono font-black text-sm text-emerald-700">
                                    <span>
                                        -{{ coupon.discount_type === 'percent'
                                            ? `${coupon.discount_value}%`
                                            : `${Number(coupon.discount_value).toFixed(2)} PLN` }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-500 mt-0.5">
                                    {{ formatMonthsLabel(coupon.duration_months) }}
                                </div>
                            </td>

                            <!-- ZAKRES MODUŁÓW -->
                            <td class="py-4 px-4">
                                <div v-if="!coupon.applicable_modules || coupon.applicable_modules.length === 0">
                                    <span class="px-2 py-0.5 rounded bg-blue-50 text-blue-700 font-bold text-[11px]">
                                        Wszystkie moduły
                                    </span>
                                </div>
                                <div v-else class="flex flex-wrap gap-1 max-w-[220px]">
                                    <span
                                        v-for="modKey in coupon.applicable_modules"
                                        :key="modKey"
                                        class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-mono text-[10px] font-bold"
                                    >
                                        {{ moduleNameMap[modKey] || modKey }}
                                    </span>
                                </div>
                            </td>

                            <!-- WYKORZYSTANIE LIMITU -->
                            <td class="py-4 px-4 whitespace-nowrap">
                                <div class="font-mono font-bold text-slate-800">
                                    {{ coupon.used_count }} / {{ coupon.max_uses !== null ? coupon.max_uses : '∞' }}
                                </div>
                                <div v-if="coupon.max_uses !== null" class="w-24 h-1.5 bg-slate-100 rounded-full overflow-hidden mt-1.5">
                                    <div
                                        class="h-full rounded-full transition-all"
                                        :class="getUsagePercentage(coupon) >= 100 ? 'bg-amber-500' : 'bg-emerald-500'"
                                        :style="{ width: `${getUsagePercentage(coupon)}%` }"
                                    ></div>
                                </div>
                                <div v-else class="text-[10px] text-slate-400 mt-0.5">
                                    Bez limitu użyć
                                </div>
                            </td>

                            <!-- OKRES WAŻNOŚCI -->
                            <td class="py-4 px-4 font-mono text-[11px] text-slate-600 whitespace-nowrap">
                                <div v-if="!coupon.valid_from && !coupon.valid_until" class="text-slate-400 font-sans">
                                    Bezterminowo
                                </div>
                                <div v-else class="space-y-0.5">
                                    <div>Od: <span class="font-bold">{{ coupon.valid_from || 'teraz' }}</span></div>
                                    <div>Do: <span class="font-bold">{{ coupon.valid_until || 'bez końca' }}</span></div>
                                </div>
                            </td>

                            <!-- STATUS -->
                            <td class="py-4 px-4 whitespace-nowrap">
                                <span
                                    :class="getCouponStatusBadge(coupon).classes"
                                    class="inline-flex items-center px-2.5 py-1 rounded-lg border text-[11px] font-bold"
                                >
                                    {{ getCouponStatusBadge(coupon).label }}
                                </span>
                            </td>

                            <!-- AKCJE -->
                            <td class="py-4 px-5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center space-x-1.5">
                                    <button
                                        type="button"
                                        @click="toggleCouponStatus(coupon)"
                                        :class="coupon.is_active
                                            ? 'bg-emerald-50 text-emerald-700 hover:bg-emerald-100'
                                            : 'bg-slate-100 text-slate-600 hover:bg-slate-200'"
                                        class="p-2 rounded-lg transition cursor-pointer"
                                        :title="coupon.is_active ? 'Dezaktywuj kod' : 'Aktywuj kod'"
                                    >
                                        <Power class="w-3.5 h-3.5" />
                                    </button>

                                    <button
                                        type="button"
                                        @click="openEditModal(coupon)"
                                        class="p-2 rounded-lg bg-slate-100 hover:bg-amber-100 text-slate-700 hover:text-amber-800 transition cursor-pointer"
                                        title="Edytuj kod rabatowy"
                                    >
                                        <Pencil class="w-3.5 h-3.5" />
                                    </button>

                                    <button
                                        type="button"
                                        @click="deleteCoupon(coupon)"
                                        class="p-2 rounded-lg bg-red-50 hover:bg-red-100 text-red-600 transition cursor-pointer"
                                        title="Usuń kod rabatowy"
                                    >
                                        <Trash2 class="w-3.5 h-3.5" />
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODAL TWORZENIA / EDYCJI KODU RABATOWEGO -->
    <div
        v-if="isModalOpen"
        class="fixed inset-0 bg-slate-950/60 backdrop-blur-sm flex items-center justify-center p-4 z-50"
    >
        <div class="bg-white rounded-2xl border border-slate-200 w-full max-w-2xl shadow-2xl overflow-hidden max-h-[92vh] flex flex-col">
            <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between shrink-0">
                <div class="flex items-center space-x-2.5">
                    <div class="p-2 bg-amber-500/15 text-amber-600 rounded-xl">
                        <Ticket class="w-5 h-5" />
                    </div>
                    <div>
                        <h3 class="text-sm font-black uppercase tracking-wider text-slate-900">
                            {{ editingCoupon ? `Edycja kodu: ${editingCoupon.code}` : 'Nowy kod rabatowy SaaS' }}
                        </h3>
                        <p class="text-[11px] text-slate-500">
                            Skonfiguruj zniżkę, limit użyć oraz okres obowiązywania promocji
                        </p>
                    </div>
                </div>

                <button
                    type="button"
                    @click="closeModal"
                    class="text-slate-400 hover:text-slate-600 p-1 rounded-lg transition cursor-pointer"
                >
                    <X class="w-5 h-5" />
                </button>
            </div>

            <form @submit.prevent="submitForm" class="p-6 space-y-4 overflow-y-auto">
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Kod promocyjny</label>
                        <div class="flex space-x-2">
                            <input
                                v-model="form.code"
                                type="text"
                                required
                                placeholder="np. START2026"
                                class="w-full border-slate-200 rounded-xl text-sm font-mono font-bold uppercase focus:ring-amber-500 focus:border-amber-500"
                            />
                            <button
                                type="button"
                                @click="generateRandomCode"
                                class="px-3 py-2 rounded-xl bg-slate-100 hover:bg-amber-100 text-slate-700 hover:text-amber-800 transition cursor-pointer shrink-0"
                                title="Wygeneruj losowy kod"
                            >
                                <Sparkles class="w-4 h-4" />
                            </button>
                        </div>
                        <p v-if="form.errors.code" class="text-xs text-red-600 mt-1">{{ form.errors.code }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Nazwa kampanii (wewnętrzna)</label>
                        <input
                            v-model="form.name"
                            type="text"
                            required
                            placeholder="np. Promocja Targi Gastro 2026"
                            class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                        />
                        <p v-if="form.errors.name" class="text-xs text-red-600 mt-1">{{ form.errors.name }}</p>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Typ zniżki</label>
                        <div class="grid grid-cols-2 gap-1.5">
                            <button
                                type="button"
                                @click="form.discount_type = 'percent'"
                                :class="form.discount_type === 'percent'
                                    ? 'bg-slate-900 text-amber-400 border-slate-900 font-black'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50 font-bold'"
                                class="py-2 px-2.5 rounded-xl border text-xs flex items-center justify-center space-x-1 transition cursor-pointer"
                            >
                                <Percent class="w-3.5 h-3.5" />
                                <span>Procent</span>
                            </button>
                            <button
                                type="button"
                                @click="form.discount_type = 'fixed'"
                                :class="form.discount_type === 'fixed'
                                    ? 'bg-slate-900 text-amber-400 border-slate-900 font-black'
                                    : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50 font-bold'"
                                class="py-2 px-2.5 rounded-xl border text-xs flex items-center justify-center space-x-1 transition cursor-pointer"
                            >
                                <Coins class="w-3.5 h-3.5" />
                                <span>Kwota PLN</span>
                            </button>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">
                            {{ form.discount_type === 'percent' ? 'Rabat (%)' : 'Rabat (PLN netto)' }}
                        </label>
                        <input
                            v-model="form.discount_value"
                            type="number"
                            step="0.01"
                            min="0.01"
                            :max="form.discount_type === 'percent' ? 100 : undefined"
                            required
                            class="w-full border-slate-200 rounded-xl text-sm font-mono font-bold focus:ring-amber-500 focus:border-amber-500"
                        />
                        <p v-if="form.errors.discount_value" class="text-xs text-red-600 mt-1">{{ form.errors.discount_value }}</p>
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Czas trwania (mies.)</label>
                        <input
                            v-model="form.duration_months"
                            type="number"
                            min="1"
                            max="60"
                            placeholder="Bezterminowo"
                            class="w-full border-slate-200 rounded-xl text-sm font-mono focus:ring-amber-500 focus:border-amber-500"
                        />
                        <span class="text-[10px] text-slate-400">Puste = na zawsze</span>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Limit użyć (łącznie)</label>
                        <input
                            v-model="form.max_uses"
                            type="number"
                            min="1"
                            placeholder="Bez limitu"
                            class="w-full border-slate-200 rounded-xl text-sm font-mono focus:ring-amber-500 focus:border-amber-500"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Ważny od</label>
                        <input
                            v-model="form.valid_from"
                            type="date"
                            class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                        />
                    </div>

                    <div>
                        <label class="block text-xs font-bold uppercase text-slate-500 mb-1">Ważny do</label>
                        <input
                            v-model="form.valid_until"
                            type="date"
                            class="w-full border-slate-200 rounded-xl text-sm focus:ring-amber-500 focus:border-amber-500"
                        />
                        <p v-if="form.errors.valid_until" class="text-xs text-red-600 mt-1">{{ form.errors.valid_until }}</p>
                    </div>
                </div>

                <!-- OGRANICZENIE DO MODUŁÓW -->
                <div class="bg-slate-50 rounded-xl border border-slate-200 p-4 space-y-2">
                    <div class="flex items-center justify-between">
                        <label class="text-xs font-bold uppercase text-slate-600">
                            Moduły objęte promocją (opcjonalnie)
                        </label>
                        <span class="text-[11px] text-slate-500">
                            {{ form.applicable_modules.length === 0 ? 'Dotyczy wszystkich modułów' : `Wybrano: ${form.applicable_modules.length}` }}
                        </span>
                    </div>

                    <div class="flex flex-wrap gap-2 pt-1">
                        <button
                            v-for="mod in modules"
                            :key="mod.key"
                            type="button"
                            @click="toggleModuleSelection(mod.key)"
                            :class="form.applicable_modules.includes(mod.key)
                                ? 'bg-amber-500 text-slate-950 border-amber-500 font-black'
                                : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-100 font-bold'"
                            class="px-3 py-1.5 rounded-xl border text-xs transition cursor-pointer"
                        >
                            {{ mod.name }} ({{ mod.price_monthly }} zł)
                        </button>
                    </div>
                </div>

                <div class="flex items-center justify-between pt-2">
                    <label class="inline-flex items-center space-x-2 cursor-pointer">
                        <input
                            v-model="form.is_active"
                            type="checkbox"
                            class="rounded border-slate-300 text-amber-500 focus:ring-amber-500"
                        />
                        <span class="text-xs font-bold text-slate-700">Kod aktywny od razu po zapisaniu</span>
                    </label>

                    <div class="flex items-center space-x-3">
                        <button
                            type="button"
                            @click="closeModal"
                            class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold uppercase tracking-wider transition cursor-pointer"
                        >
                            Anuluj
                        </button>

                        <button
                            type="submit"
                            :disabled="form.processing"
                            class="px-5 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-400 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-md shadow-amber-500/20 cursor-pointer disabled:opacity-50"
                        >
                            {{ form.processing ? 'Zapisywanie...' : (editingCoupon ? 'Zapisz zmiany' : 'Utwórz kod') }}
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</template>