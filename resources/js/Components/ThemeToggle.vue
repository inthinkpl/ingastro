<!-- resources/js/Components/ThemeToggle.vue -->
<script setup>
import { useTheme } from '@/Composables/useTheme';
import { Sun, Moon } from 'lucide-vue-next';

const { isDark, toggleTheme } = useTheme();
</script>

<template>
    <button 
        @click="toggleTheme" 
        type="button"
        class="p-2.5 rounded-xl border transition-all duration-200 flex items-center justify-center space-x-2 text-xs font-bold"
        :class="[
            isDark 
                ? 'bg-slate-800 border-slate-700 text-amber-400 hover:bg-slate-700' 
                : 'bg-slate-100 border-slate-200 text-slate-700 hover:bg-slate-200'
        ]"
        :title="isDark ? 'Przełącz na motyw jasny' : 'Przełącz na motyw ciemny'"
    >
        <Sun v-if="isDark" class="w-4 h-4 text-amber-400" />
        <Moon v-else class="w-4 h-4 text-slate-600" />
        
        <span class="hidden sm:inline">
            {{ isDark ? 'Jasny' : 'Ciemny' }}
        </span>
    </button>
</template>