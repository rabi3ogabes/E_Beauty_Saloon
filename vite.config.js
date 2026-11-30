import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/map.js',
                'resources/css/filament/admin/theme.css',
                'resources/js/shop.js',
                'resources/css/pos.css',
                'resources/js/pos-offline.js',
                'resources/js/atelier-engine.js',
                'resources/js/qr-scan.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
