import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/css/ticket.css', 'resources/js/app.js'],
            refresh: true,
        }),
        tailwindcss(),
    ],
    server: {
        // The pages are served from buza.localhost / gestion.buza.localhost,
        // while Vite serves assets from localhost:5173.
        cors: {
            origin: /^https?:\/\/(?:[a-z0-9-]+\.)*buza\.localhost(?::\d+)?$/,
        },
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
