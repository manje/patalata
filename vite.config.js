import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/map.js',
                'resources/js/territory-editor.js',
            ],
            refresh: true,
        }),
    ],
    server: {
        https: false,
        host: process.env.VITE_HOST || 'localhost',
    },
});
