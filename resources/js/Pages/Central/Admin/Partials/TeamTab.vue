<script setup>
import { ref, computed } from 'vue';
import { useForm, router } from '@inertiajs/vue3';
import {
    Users, UserPlus, ShieldCheck, ShieldAlert, KeyRound,
    CheckCircle2, Ban, Crown, Headset, RefreshCw, Eye, EyeOff
} from 'lucide-vue-next';

const props = defineProps({
    teamMembers: {
        type: Array,
        default: () => [],
    },
});

const showPassword = ref(false);
const busyMemberId = ref(null);

const createForm = useForm({
    name: '',
    email: '',
    password: '',
    role: 'support',
});

const summary = computed(() => {
    const all = props.teamMembers || [];
    return {
        total: all.length,
        owners: all.filter((m) => m.role === 'owner' && m.is_active).length,
        support: all.filter((m) => m.role === 'support' && m.is_active).length,
        with2fa: all.filter((m) => m.has_2fa).length,
    };
});

const submitCreateMember = () => {
    createForm.post(route('central.admin.team.store'), {
        preserveScroll: true,
        onSuccess: () => {
            createForm.reset();
            createForm.role = 'support';
            showPassword.value = false;
        },
    });
};

const updateMember = (member, patch) => {
    busyMemberId.value = member.id;
    router.put(
        route('central.admin.team.update', member.id),
        {
            role: patch.role ?? member.role,
            is_active: patch.is_active ?? member.is_active,
        },
        {
            preserveScroll: true,
            onFinish: () => {
                busyMemberId.value = null;
            },
        }
    );
};

const toggleRole = (member) => {
    const nextRole = member.role === 'owner' ? 'support' : 'owner';
    const label = nextRole === 'owner' ? 'Owner (pełny dostęp)' : 'Support (ograniczony dostęp)';
    if (!confirm(`Zmienić rolę użytkownika ${member.email} na ${label}?`)) {
        return;
    }
    updateMember(member, { role: nextRole });
};

const toggleActive = (member) => {
    const nextState = !member.is_active;
    const actionLabel = nextState ? 'aktywować' : 'dezaktywować';
    if (!confirm(`Czy na pewno chcesz ${actionLabel} konto ${member.email}?`)) {
        return;
    }
    updateMember(member, { is_active: nextState });
};

const resetTwoFactor = (member) => {
    if (!confirm(`Zresetować 2FA (TOTP i kody zapasowe) dla ${member.email}? Przy kolejnym logowaniu użytkownik będzie musiał skonfigurować je od nowa.`)) {
        return;
    }
    busyMemberId.value = member.id;
    router.post(
        route('central.admin.team.reset_2fa', member.id),
        {},
        {
            preserveScroll: true,
            onFinish: () => {
                busyMemberId.value = null;
            },
        }
    );
};
</script>

<template>
    <div class="space-y-6">
        <!-- GÓRNE METRYKI ZESPOŁU HQ -->
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                <div class="p-3.5 bg-blue-50 text-blue-600 rounded-xl">
                    <Users class="w-6 h-6" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Konta HQ</div>
                    <div class="text-2xl font-black font-mono text-slate-900">{{ summary.total }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Łącznie w zespole</div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                <div class="p-3.5 bg-amber-50 text-amber-600 rounded-xl">
                    <Crown class="w-6 h-6" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Aktywni Owner</div>
                    <div class="text-2xl font-black font-mono text-amber-600">{{ summary.owners }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Pełne uprawnienia</div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                <div class="p-3.5 bg-slate-100 text-slate-600 rounded-xl">
                    <Headset class="w-6 h-6" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Aktywny Support</div>
                    <div class="text-2xl font-black font-mono text-slate-900">{{ summary.support }}</div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Podgląd & diagnostyka</div>
                </div>
            </div>

            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm flex items-center space-x-4">
                <div
                    class="p-3.5 rounded-xl"
                    :class="summary.with2fa === summary.total ? 'bg-emerald-50 text-emerald-600' : 'bg-amber-50 text-amber-600'"
                >
                    <ShieldCheck class="w-6 h-6" />
                </div>
                <div>
                    <div class="text-[11px] font-bold text-slate-500 uppercase tracking-wider">Aktywne 2FA</div>
                    <div class="text-2xl font-black font-mono text-emerald-600">
                        {{ summary.with2fa }}<span class="text-sm text-slate-400">/{{ summary.total }}</span>
                    </div>
                    <div class="text-[11px] text-slate-400 mt-0.5">Wymagane przy logowaniu</div>
                </div>
            </div>
        </div>

        <!-- FORMULARZ DODAWANIA CZŁONKA ZESPOŁU -->
        <div class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-4">
            <div>
                <h2 class="text-base font-black text-slate-900">Dodaj konto do zespołu InGastro HQ</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Nowy użytkownik otrzyma wymóg konfiguracji 2FA (TOTP) przy pierwszym logowaniu. Rola <span class="font-bold text-slate-700">Support</span> nie ma dostępu do backupów baz, cenników, kodów rabatowych, KSeF ani trwałego usuwania lokali.
                </p>
            </div>

            <form @submit.prevent="submitCreateMember" class="grid grid-cols-1 md:grid-cols-12 gap-4 items-end">
                <div class="md:col-span-3">
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                        Imię i nazwisko
                    </label>
                    <input
                        v-model="createForm.name"
                        type="text"
                        placeholder="np. Jan Kowalski"
                        class="w-full rounded-xl border-slate-200 bg-slate-50 text-sm text-slate-900 placeholder-slate-400 focus:border-amber-500 focus:ring-amber-500"
                        required
                    />
                    <p v-if="createForm.errors.name" class="text-xs text-red-600 font-semibold mt-1">
                        {{ createForm.errors.name }}
                    </p>
                </div>

                <div class="md:col-span-3">
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                        Adres e-mail
                    </label>
                    <input
                        v-model="createForm.email"
                        type="email"
                        placeholder="support@ingastro.pl"
                        class="w-full rounded-xl border-slate-200 bg-slate-50 text-sm font-mono text-slate-900 placeholder-slate-400 focus:border-amber-500 focus:ring-amber-500"
                        required
                    />
                    <p v-if="createForm.errors.email" class="text-xs text-red-600 font-semibold mt-1">
                        {{ createForm.errors.email }}
                    </p>
                </div>

                <div class="md:col-span-2">
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                        Hasło (min. 10)
                    </label>
                    <div class="relative">
                        <input
                            v-model="createForm.password"
                            :type="showPassword ? 'text' : 'password'"
                            minlength="10"
                            placeholder="••••••••••"
                            class="w-full pr-9 rounded-xl border-slate-200 bg-slate-50 text-sm font-mono text-slate-900 placeholder-slate-400 focus:border-amber-500 focus:ring-amber-500"
                            required
                        />
                        <button
                            type="button"
                            @click="showPassword = !showPassword"
                            class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600 cursor-pointer"
                            title="Pokaż/ukryj hasło"
                        >
                            <EyeOff v-if="showPassword" class="w-4 h-4" />
                            <Eye v-else class="w-4 h-4" />
                        </button>
                    </div>
                    <p v-if="createForm.errors.password" class="text-xs text-red-600 font-semibold mt-1">
                        {{ createForm.errors.password }}
                    </p>
                </div>

                <div class="md:col-span-2">
                    <label class="block text-[11px] font-bold uppercase tracking-wider text-slate-600 mb-1.5">
                        Rola
                    </label>
                    <select
                        v-model="createForm.role"
                        class="w-full rounded-xl border-slate-200 bg-slate-50 text-sm font-semibold text-slate-800 focus:border-amber-500 focus:ring-amber-500"
                    >
                        <option value="support">Support</option>
                        <option value="owner">Owner (Pełny)</option>
                    </select>
                </div>

                <div class="md:col-span-2">
                    <button
                        type="submit"
                        :disabled="createForm.processing"
                        class="w-full inline-flex items-center justify-center space-x-1.5 px-4 py-2.5 rounded-xl bg-amber-500 hover:bg-amber-600 text-slate-950 text-xs font-black uppercase tracking-wider transition shadow-sm cursor-pointer disabled:opacity-50 whitespace-nowrap"
                    >
                        <UserPlus class="w-4 h-4" />
                        <span>{{ createForm.processing ? 'Dodawanie...' : 'Dodaj konto' }}</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- TABELA CZŁONKÓW ZESPOŁU -->
        <div class="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-[11px] font-bold uppercase tracking-wider text-slate-500">
                        <tr>
                            <th class="px-5 py-3.5 text-left">Użytkownik</th>
                            <th class="px-5 py-3.5 text-left">Rola</th>
                            <th class="px-5 py-3.5 text-left">Status & 2FA</th>
                            <th class="px-5 py-3.5 text-left">Ostatnie logowanie</th>
                            <th class="px-5 py-3.5 text-right">Akcje</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        <tr v-if="!teamMembers.length">
                            <td colspan="5" class="px-5 py-10 text-center text-xs text-slate-400 font-medium">
                                Brak kont zespołu do wyświetlenia.
                            </td>
                        </tr>

                        <tr
                            v-for="member in teamMembers"
                            :key="member.id"
                            class="hover:bg-slate-50/80 transition"
                            :class="{ 'opacity-60': !member.is_active }"
                        >
                            <td class="px-5 py-4">
                                <div class="font-bold text-slate-900">{{ member.name }}</div>
                                <div class="text-xs font-mono text-slate-500">{{ member.email }}</div>
                            </td>

                            <td class="px-5 py-4">
                                <span
                                    class="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                                    :class="member.role === 'owner'
                                        ? 'bg-amber-50 text-amber-800 border-amber-200'
                                        : 'bg-slate-100 text-slate-700 border-slate-200'"
                                >
                                    <Crown v-if="member.role === 'owner'" class="w-3 h-3" />
                                    <Headset v-else class="w-3 h-3" />
                                    <span>{{ member.role === 'owner' ? 'Owner' : 'Support' }}</span>
                                </span>
                            </td>

                            <td class="px-5 py-4">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <span
                                        class="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                                        :class="member.is_active
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                            : 'bg-red-50 text-red-700 border-red-200'"
                                    >
                                        <CheckCircle2 v-if="member.is_active" class="w-3 h-3" />
                                        <Ban v-else class="w-3 h-3" />
                                        <span>{{ member.is_active ? 'Aktywne' : 'Zablokowane' }}</span>
                                    </span>

                                    <span
                                        class="inline-flex items-center space-x-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold border"
                                        :class="member.has_2fa
                                            ? 'bg-emerald-50 text-emerald-700 border-emerald-200'
                                            : 'bg-amber-50 text-amber-800 border-amber-200'"
                                    >
                                        <ShieldCheck v-if="member.has_2fa" class="w-3 h-3" />
                                        <ShieldAlert v-else class="w-3 h-3" />
                                        <span>{{ member.has_2fa ? '2FA OK' : 'Oczekuje na 2FA' }}</span>
                                    </span>
                                </div>
                            </td>

                            <td class="px-5 py-4 text-xs font-mono text-slate-500">
                                {{ member.last_login_at || 'Nigdy' }}
                            </td>

                            <td class="px-5 py-4 text-right">
                                <div class="inline-flex flex-wrap justify-end gap-1.5">
                                    <button
                                        type="button"
                                        @click="toggleRole(member)"
                                        :disabled="busyMemberId === member.id"
                                        class="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-lg bg-slate-100 hover:bg-amber-100 text-slate-700 hover:text-amber-800 text-xs font-bold transition cursor-pointer disabled:opacity-50"
                                    >
                                        <RefreshCw v-if="busyMemberId === member.id" class="w-3 h-3 animate-spin" />
                                        <span>{{ member.role === 'owner' ? 'Zmień na Support' : 'Zmień na Owner' }}</span>
                                    </button>

                                    <button
                                        v-if="member.has_2fa"
                                        type="button"
                                        @click="resetTwoFactor(member)"
                                        :disabled="busyMemberId === member.id"
                                        class="inline-flex items-center space-x-1 px-2.5 py-1.5 rounded-lg bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-xs font-bold transition cursor-pointer disabled:opacity-50"
                                        title="Wymuś ponowną konfigurację 2FA"
                                    >
                                        <KeyRound class="w-3 h-3" />
                                        <span>Reset 2FA</span>
                                    </button>

                                    <button
                                        type="button"
                                        @click="toggleActive(member)"
                                        :disabled="busyMemberId === member.id"
                                        class="px-2.5 py-1.5 rounded-lg text-xs font-bold transition border cursor-pointer disabled:opacity-50"
                                        :class="member.is_active
                                            ? 'bg-red-50 hover:bg-red-100 text-red-700 border-red-200'
                                            : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border-emerald-200'"
                                    >
                                        {{ member.is_active ? 'Dezaktywuj' : 'Aktywuj' }}
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</template>