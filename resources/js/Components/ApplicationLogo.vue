<script setup>
import { Utensils } from 'lucide-vue-next';

defineProps({
    showText: { type: Boolean, default: true }
});
</script>

<template>
    <div class="inline-flex items-center space-x-3 select-none">
        <div class="p-2.5 bg-amber-500 rounded-xl text-slate-950 shadow-md shadow-amber-500/20 flex items-center justify-center">
            <Utensils class="w-6 h-6" />
        </div>
        <span v-if="showText" class="text-2xl font-black text-slate-900 dark:text-white tracking-tight">
            InGastro <span class="text-amber-500">SaaS</span>
        </span>
    </div>
</template>