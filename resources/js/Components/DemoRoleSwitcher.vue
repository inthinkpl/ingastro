<script setup>
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { Store, ShoppingCart, ChefHat, Truck, BarChart3, ShieldCheck } from 'lucide-vue-next';

const page = usePage();
const isDemo = computed(() => {
    if (Boolean(page.props.is_demo)) return true;
    return typeof window !== 'undefined' && window.location.hostname.startsWith('demo.');
});

const currentUrl = computed(() => page.url || '');
const currentRole = computed(() => page.props.auth?.role || page.props.auth?.user?.role || 'guest');

const roles = [
    { key: 'shop',    label: 'Sklep Klienta', icon: Store,        match: (url) => url === '/' || url.startsWith('/menu') },
    { key: 'staff',   label: 'Kelner (POS)',  icon: ShoppingCart, match: (url) => url.startsWith('/pos') },
    { key: 'chef',    label: 'Kuchnia (KDS)', icon: ChefHat,      match: (url) => url.startsWith('/kds') },
    { key: 'driver',  label: 'Kurier',        icon: Truck,        match: (url) => url.startsWith('/driver') },
    { key: 'manager', label: 'Manager (BI)',  icon: BarChart3,    match: (url) => url.startsWith('/manager/dashboard') },
    { key: 'admin',   label: 'Admin / ERP',   icon: ShieldCheck,  match: (url, role) => url.startsWith('/dashboard') && role === 'admin' },
];

const switchTo = (roleKey) => {
    if (roleKey === 'shop') {
        window.location.href = '/';
        return;
    }
    window.location.href = `/demo-login?role=${encodeURIComponent(roleKey)}`;
};
</script>

<template>
    <div
        v-if="isDemo"
        class="fixed bottom-3 left-1/2 -translate-x-1/2 z-50 max-w-[96vw] bg-slate-950/95 backdrop-blur-md border border-amber-500/40 rounded-2xl px-3 py-2 shadow-2xl flex items-center gap-1.5 overflow-x-auto"
    >
        <span class="text-[10px] font-black uppercase tracking-wider text-amber-400 px-2 shrink-0 hidden md:inline">
            Przełącz rolę:
        </span>

        <button
            v-for="item in roles"
            :key="item.key"
            type="button"
            @click="switchTo(item.key)"
            :class="item.match(currentUrl, currentRole)
                ? 'bg-amber-500 text-slate-950 font-black shadow'
                : 'bg-slate-900 hover:bg-slate-800 text-slate-200 font-semibold'"
            class="px-2.5 py-1.5 rounded-xl text-xs inline-flex items-center gap-1.5 transition shrink-0 cursor-pointer"
        >
            <component :is="item.icon" class="w-3.5 h-3.5" />
            <span>{{ item.label }}</span>
        </button>
    </div>
</template>