// resources/js/Composables/useTheme.js
import { ref, onMounted } from 'vue';

const isDark = ref(false);

export function useTheme() {
    const initTheme = () => {
        const savedTheme = localStorage.getItem('ingastro_admin_theme');
        
        if (savedTheme === 'dark' || (!savedTheme && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            isDark.value = true;
            document.documentElement.classList.add('dark');
        } else {
            isDark.value = false;
            document.documentElement.classList.remove('dark');
        }
    };

    const toggleTheme = () => {
        isDark.value = !isDark.value;
        if (isDark.value) {
            document.documentElement.classList.add('dark');
            localStorage.setItem('ingastro_admin_theme', 'dark');
        } else {
            document.documentElement.classList.remove('dark');
            localStorage.setItem('ingastro_admin_theme', 'light');
        }
    };

    onMounted(() => {
        initTheme();
    });

    return {
        isDark,
        toggleTheme,
        initTheme,
    };
}