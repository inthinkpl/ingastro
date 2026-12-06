import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue';
import { VitePWA } from 'vite-plugin-pwa';

export default defineConfig({
    plugins: [
        laravel({ input: ['resources/js/app.js', 'resources/css/app.css'], refresh: true }),
        vue(),
        VitePWA({
            registerType: 'autoUpdate',
            manifest: {
                name: 'Ingastro.pl',
                short_name: 'ingastro',
                description: 'Zamawiaj ulubione dania z ingastro',
                theme_color: '#e11d48',
                background_color: '#ffffff',
                display: 'standalone',
                icons: [
                    { src: '/images/ingastro-icon.svg', sizes: 'any', type: 'image/svg+xml' }
                ]
            }
        })
    ],
});