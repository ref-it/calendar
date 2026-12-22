import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/fontawesome.css',
                'resources/js/app.js',
                'resources/js/calendar.js',
                'resources/js/map.js',
                'resources/js/monitor.js',
            ],
            refresh: ['resources/views/**/*'],
        }),
        tailwindcss(),
    ],
    server: {
        cors: true,
    },
});
