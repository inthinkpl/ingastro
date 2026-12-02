<script setup>
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { Store } from 'lucide-vue-next';
import ApplicationLogo from '@/Components/ApplicationLogo.vue';

const page = usePage();

const tenantDisplayName = computed(() => {
    if (page.props.restaurant?.name) {
        return page.props.restaurant.name;
    }
    if (typeof window !== 'undefined') {
        const host = window.location.hostname;
        const sub = host.split('.')[0];
        if (sub && sub !== 'localhost' && sub !== 'ingastro' && sub !== 'www') {
            return sub.charAt(0).toUpperCase() + sub.slice(1);
        }
    }
    return 'Panel Lokalu';
});
</script>

<template>
    <div class="min-h-screen flex flex-col justify-center items-center px-4 py-8 bg-slate-50 text-slate-800 font-sans antialiased selection:bg-amber-500 selection:text-white">
        
        <!-- LOGO SYSTEMU -->
        <div class="mb-6 text-center space-y-3">
            <Link href="/" class="inline-block">
                <ApplicationLogo />
            </Link>

            <div class="flex justify-center">
                <span class="inline-flex items-center space-x-1.5 px-3.5 py-1 rounded-full bg-amber-100 border border-amber-300 text-amber-900 text-xs font-bold uppercase tracking-wider">
                    <Store class="w-3.5 h-3.5 text-amber-600" />
                    <span>{{ tenantDisplayName }}</span>
                </span>
            </div>
        </div>

        <!-- KARTA FORMULARZA -->
        <div class="w-full sm:max-w-md bg-white border border-slate-200 rounded-3xl p-7 sm:p-8 shadow-xl space-y-6">
            <slot />
        </div>

        <!-- STOPKA -->
        <div class="mt-8 text-center text-[11px] text-slate-400">
            &copy; {{ new Date().getFullYear() }} InGastro SaaS &bull; System POS, KDS &amp; E-Commerce dla Gastronomii
        </div>
    </div>
</template>